<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOnboardingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('start-onboarding') ?? false;
    }

    public function rules(): array
    {
        $user = Rule::exists('users', 'id')->where('status', 'active');

        return [
            'hr_owner_user_id' => ['nullable', 'integer', $user],
            'manager_user_id' => ['nullable', 'integer', $user],
            'it_owner_user_id' => ['nullable', 'integer', $user],
            'buddy_employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('is_active', true)->whereNull('deleted_at')],
            '_modal' => 'nullable|string|max:100',
        ];
    }

    public function attributes(): array
    {
        return ['hr_owner_user_id' => 'người phụ trách nhân sự', 'manager_user_id' => 'trưởng bộ phận', 'it_owner_user_id' => 'phụ trách thiết bị, tài khoản', 'buddy_employee_id' => 'người đồng hành'];
    }

    /** Có gửi key nào thì cập nhật key đó (rỗng = bỏ người phụ trách). */
    public function owners(): array
    {
        $out = [];
        foreach (['hr_owner_user_id', 'manager_user_id', 'it_owner_user_id', 'buddy_employee_id'] as $key) {
            if ($this->has($key)) {
                $out[$key] = $this->filled($key) ? (int) $this->input($key) : null;
            }
        }

        return $out;
    }
}
