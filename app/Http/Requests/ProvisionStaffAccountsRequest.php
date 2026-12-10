<?php

namespace App\Http\Requests;

use App\Services\Hr\Accounts\StaffAccountService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProvisionStaffAccountsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('provision-staff-accounts') ?? false;
    }

    public function rules(): array
    {
        return [
            'employee_ids' => ['required', 'array', 'min:1', 'max:'.StaffAccountService::MAX_BATCH],
            'employee_ids.*' => ['integer', 'distinct'],
            'role' => ['required', 'string', Rule::in(StaffAccountService::ASSIGNABLE_ROLES)],
            '_modal' => 'nullable|string|max:100',
        ];
    }

    public function attributes(): array
    {
        return ['employee_ids' => 'danh sách nhân viên', 'role' => 'vai trò'];
    }

    public function messages(): array
    {
        return [
            'employee_ids.required' => 'Hãy chọn ít nhất một nhân viên chưa có tài khoản.',
            'employee_ids.max' => 'Mỗi lần chỉ cấp tối đa '.StaffAccountService::MAX_BATCH.' tài khoản.',
            'role.in' => 'Chỉ được cấp vai trò Nhân viên hoặc Trưởng nhóm tại đây.',
        ];
    }
}
