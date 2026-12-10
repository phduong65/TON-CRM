<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasPersonnelProfileRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HrProfileRequest extends FormRequest
{
    use HasPersonnelProfileRules;

    public function authorize(): bool
    {
        return $this->user()?->can('edit-hr-profiles') ?? false;
    }

    public function rules(): array
    {
        $employee = $this->route('employee');
        $rules = [
            'name' => 'sometimes|required|string|max:255',
            'phone' => 'sometimes|nullable|string|max:20',
            'email' => ['sometimes', $employee?->user_id ? 'required' : 'nullable', 'email', 'max:255',
                Rule::unique('employees', 'email')->ignore($employee)->whereNull('deleted_at'),
                Rule::unique('users', 'email')->ignore($employee?->user_id)],
            'employment_type' => 'sometimes|required|in:full_time,part_time,probation,intern',
            'joined_at' => 'sometimes|nullable|date',
            ...$this->personnelProfileRules(),
            'branch_id' => 'required|integer|exists:branches,id,deleted_at,NULL',
            'team_id' => 'nullable|integer|exists:teams,id,deleted_at,NULL',
            'position_id' => 'nullable|integer|exists:positions,id',
            'reason' => 'nullable|string|max:500',
        ];

        return $rules;
    }
}
