<?php

namespace App\Http\Requests;

use App\Services\Hr\HrAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartOnboardingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('start-onboarding') ?? false;
    }

    public function rules(): array
    {
        $access = app(HrAccess::class);
        $user = Rule::exists('users', 'id')->where('status', 'active');

        return [
            'employee_id' => ['required', 'integer', function (string $attribute, mixed $value, \Closure $fail) use ($access) {
                if (! $access->employees($this->user())->where('is_active', true)->whereKey($value)->exists()) {
                    $fail('Nhân viên không thuộc phạm vi quản lý hoặc đã nghỉ việc.');
                }
            }],
            'template_id' => ['required', 'integer', Rule::exists('onboarding_templates', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'start_date' => 'required|date',
            'hr_owner_user_id' => ['nullable', 'integer', $user],
            'manager_user_id' => ['nullable', 'integer', $user],
            'it_owner_user_id' => ['nullable', 'integer', $user],
            'buddy_employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('is_active', true)->whereNull('deleted_at'), 'different:employee_id'],
            '_modal' => 'nullable|string|max:100',
        ];
    }

    public function attributes(): array
    {
        return ['employee_id' => 'nhân viên', 'template_id' => 'mẫu hành trình', 'start_date' => 'ngày đi làm', 'hr_owner_user_id' => 'người phụ trách nhân sự',
            'manager_user_id' => 'trưởng bộ phận', 'it_owner_user_id' => 'phụ trách thiết bị, tài khoản', 'buddy_employee_id' => 'người đồng hành'];
    }

    /** Ô để trống = dùng người phụ trách mặc định. */
    public function owners(): array
    {
        return array_filter($this->only(['hr_owner_user_id', 'manager_user_id', 'it_owner_user_id', 'buddy_employee_id']), fn ($v) => $v !== null && $v !== '');
    }
}
