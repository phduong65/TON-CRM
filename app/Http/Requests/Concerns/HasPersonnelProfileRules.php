<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rule;

trait HasPersonnelProfileRules
{
    protected function personnelProfileRules(): array
    {
        $rules = [
            'date_of_birth' => 'nullable|date|before:today',
            'gender' => 'nullable|in:male,female,other',
            'ethnicity' => 'nullable|string|max:100',
            'hometown' => 'nullable|string|max:255',
            'education_level' => 'nullable|string|max:100',
            'marital_status' => 'nullable|in:single,married,divorced,widowed,other',
            'address' => 'nullable|string|max:1000',
            'emergency_name' => 'nullable|string|max:255',
            'emergency_relationship' => 'nullable|string|max:100',
            'emergency_phone' => 'nullable|string|max:30',
        ];
        $sensitive = $this->user()?->can('view-sensitive-employee-data');
        foreach (['identity_number', 'tax_number', 'insurance_number', 'bank_name', 'bank_account', 'bank_account_holder', 'bank_branch'] as $field) {
            $rules[$field] = $sensitive ? 'nullable|string|max:255' : 'prohibited';
        }
        $rules['identity_issued_on'] = $sensitive
            ? ['nullable', 'date', 'before_or_equal:today', Rule::when($this->filled('date_of_birth'), 'after_or_equal:date_of_birth')]
            : 'prohibited';
        if ($sensitive) {
            $rules['bank_account'] = ['nullable', 'string', 'max:255', $this->bankAccountRule()];
        }
        $rules['salary_payment_method'] = $sensitive ? 'nullable|in:bank,cash' : 'prohibited';
        foreach (['dependents_count', 'young_children_count'] as $field) {
            $rules[$field] = $sensitive ? 'nullable|integer|min:0|max:99' : 'prohibited';
        }

        return $rules;
    }

    /**
     * Số tài khoản: bỏ khoảng trắng rồi chỉ gồm chữ, số, gạch nối, 4–30 ký tự. Dữ liệu cũ không khớp vẫn lưu lại được nếu người dùng
     * không đổi trường này (form gửi lại giá trị cũ), nên chỉ kiểm khi giá trị thực sự thay đổi.
     */
    private function bankAccountRule(): \Closure
    {
        $employee = $this->route('employee');
        $current = $employee instanceof \App\Models\Employee ? (string) $employee->hrProfile?->bank_account : '';

        return function (string $attribute, mixed $value, \Closure $fail) use ($current) {
            $value = (string) $value;
            if ($value === '' || $value === $current) {
                return;
            }
            if (! preg_match('/^[A-Za-z0-9-]{4,30}$/', preg_replace('/\s+/u', '', $value))) {
                $fail('Số tài khoản chỉ gồm chữ, số, dấu gạch nối (4–30 ký tự, khoảng trắng được bỏ qua).');
            }
        };
    }
}
