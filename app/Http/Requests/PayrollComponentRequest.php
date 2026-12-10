<?php

namespace App\Http\Requests;

use App\Models\PayrollComponent;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayrollComponentRequest extends FormRequest
{
    public const MONEY_FIELDS = ['default_amount', 'tax_exempt_cap'];

    protected function prepareForValidation(): void
    {
        $data = [];
        foreach (self::MONEY_FIELDS as $field) {
            if ($this->has($field)) {
                $data[$field] = AssetRequest::normalizeMoney($this->input($field));
            }
        }
        foreach (['rate', 'attendance_threshold_pct'] as $field) {
            if (is_string($this->input($field))) {
                $data[$field] = str_replace(',', '.', trim($this->input($field)));
            }
        }
        $this->merge($data);
    }

    public function authorize(): bool
    {
        return $this->user()?->can('edit-payroll-settings') ?? false;
    }

    public function rules(): array
    {
        $current = $this->route('component');
        $branchId = $current ? $current->branch_id : ($this->filled('branch_id') ? (int) $this->input('branch_id') : null);
        $money = ['nullable', 'numeric', 'min:0', 'max:'.\App\Services\Hr\Payroll\Money::MAX];

        return [
            'branch_id' => [$current ? 'prohibited' : 'nullable', 'integer', 'exists:branches,id,deleted_at,NULL'],
            'code' => [$current ? 'prohibited' : 'required', 'string', 'max:50', 'regex:/^[a-z0-9_]+$/',
                Rule::unique('payroll_components', 'code')->where('branch_key', (int) $branchId)],
            'name' => ['required', 'string', 'max:150'],
            'group' => ['required', Rule::in(array_keys(PayrollComponent::GROUPS))],
            'calc_type' => ['required', Rule::in(array_keys(PayrollComponent::CALC_TYPES))],
            'day_basis' => ['required', Rule::in(array_keys(PayrollComponent::DAY_BASES))],
            'default_amount' => ['nullable', 'numeric', 'min:0', 'max:'.\App\Services\Hr\Payroll\Money::MAX],
            'rate' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'attendance_threshold_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'prorate_partial_month' => ['nullable', 'boolean'],
            'is_taxable' => ['nullable', 'boolean'],
            'tax_exempt_cap' => $money,
            'counts_for_insurance' => ['nullable', 'boolean'],
            'show_on_payslip' => ['nullable', 'boolean'],
            'contract_aliases' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
            '_modal' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $calc = $this->input('calc_type');
            if ($calc === 'pct_insured_salary' && ! $this->filled('rate')) {
                $validator->errors()->add('rate', 'Khoản tính theo % lương đóng bảo hiểm cần nhập tỷ lệ.');
            }
            if ($calc !== 'pct_insured_salary' && $this->filled('rate')) {
                $validator->errors()->add('rate', 'Tỷ lệ chỉ dùng cho cách tính theo % lương đóng bảo hiểm.');
            }
            if ($calc === 'full_if_threshold' && ! $this->filled('attendance_threshold_pct')) {
                $validator->errors()->add('attendance_threshold_pct', 'Khoản đủ nếu đạt ngưỡng cần nhập ngưỡng chuyên cần (%).');
            }
            if ($calc !== 'full_if_threshold' && $this->filled('attendance_threshold_pct')) {
                $validator->errors()->add('attendance_threshold_pct', 'Ngưỡng chuyên cần chỉ dùng cho cách tính "Đủ nếu đạt ngưỡng".');
            }
            if ($this->boolean('is_taxable') && $this->filled('tax_exempt_cap')) {
                $validator->errors()->add('tax_exempt_cap', 'Trần miễn thuế chỉ áp dụng cho khoản không chịu thuế.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['name' => 'tên khoản', 'code' => 'mã khoản', 'group' => 'nhóm', 'calc_type' => 'cách tính', 'default_amount' => 'số tiền mặc định',
            'rate' => 'tỷ lệ', 'attendance_threshold_pct' => 'ngưỡng chuyên cần', 'tax_exempt_cap' => 'trần miễn thuế', 'contract_aliases' => 'tên gọi trong hợp đồng'];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = collect($this->validated())->except(['_modal', 'contract_aliases', 'branch_id'])->all();
        foreach (['prorate_partial_month', 'is_taxable', 'counts_for_insurance', 'show_on_payslip', 'is_active'] as $flag) {
            $data[$flag] = $this->boolean($flag);
        }
        foreach (['rate', 'attendance_threshold_pct', 'tax_exempt_cap'] as $nullable) {
            $data[$nullable] = $this->filled($nullable) ? $this->input($nullable) : null;
        }
        $data['default_amount'] = $this->filled('default_amount') ? $this->input('default_amount') : 0;
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['contract_aliases'] = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $this->input('contract_aliases'))), fn ($v) => $v !== '')));
        // Khoản khấu trừ là khoản trừ sau thuế: không chịu thuế, không tính vào lương đóng bảo hiểm.
        if ($data['group'] === 'deduction') {
            $data['is_taxable'] = false;
            $data['counts_for_insurance'] = false;
            $data['tax_exempt_cap'] = null;
        }

        return $data;
    }

    public function branchId(): ?int
    {
        return $this->filled('branch_id') ? (int) $this->input('branch_id') : null;
    }
}
