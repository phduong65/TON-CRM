<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasPersonnelProfileRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmployeeRequest extends FormRequest
{
    use HasPersonnelProfileRules;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            ...$this->personnelProfileRules(),
            'reason' => 'nullable|string|max:500',
            'code' => ['required', 'string', 'max:50', Rule::unique('employees', 'code')->whereNull('deleted_at')],
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('employees', 'email')->whereNull('deleted_at'), 'unique:users,email'],
            'phone' => 'nullable|string|max:20',
            'position_id' => 'nullable|exists:positions,id',
            'branch_id' => 'required|exists:branches,id',
            'team_id' => 'required|exists:teams,id',
            'is_active' => 'boolean',
            'joined_at' => 'nullable|date',
            'employment_type' => 'required|in:full_time,part_time,probation,intern',
            'is_office' => 'boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Mã nhân viên là bắt buộc.',
            'code.unique' => 'Mã nhân viên đã tồn tại.',
            'name.required' => 'Tên nhân viên là bắt buộc.',
            'email.required' => 'Email là bắt buộc để tạo tài khoản đăng nhập.',
            'email.unique' => 'Email này đã được sử dụng.',
            'branch_id.required' => 'Vui lòng chọn chi nhánh.',
            'branch_id.exists' => 'Chi nhánh không hợp lệ.',
            'team_id.required' => 'Vui lòng chọn đội nhóm.',
            'team_id.exists' => 'Đội nhóm không hợp lệ.',
        ];
    }
}
