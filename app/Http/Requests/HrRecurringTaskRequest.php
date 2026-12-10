<?php

namespace App\Http\Requests;

use App\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HrRecurringTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-hr-recurring-tasks') ?? false;
    }

    public function rules(): array
    {
        $user = $this->user();
        $allowedBranches = $user->can('manage-hr-all-branches')
            ? Branch::pluck('id')->all()
            : array_filter([(int) $user->employee?->branch_id]);

        return [
            'name' => 'required|string|max:150',
            'day_of_month' => 'required|integer|min:1|max:31',
            'remind_before_days' => 'required|integer|min:0|max:31',
            'shift_weekend' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0|max:100000',
            'owner_user_id' => 'nullable|integer|exists:users,id',
            'target_route' => ['nullable', 'string', 'max:100', Rule::in(array_keys(config('hr-inbox.recurring_routes', [])))],
            'branch_id' => ['nullable', 'integer', Rule::in($allowedBranches)],
        ];
    }

    public function payload(): array
    {
        $data = $this->validated();
        $data['shift_weekend'] = $this->boolean('shift_weekend');
        $data['is_active'] = $this->boolean('is_active');
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['target_route'] = $data['target_route'] ?? null;
        $data['branch_id'] = $data['branch_id'] ?? null;
        $data['owner_user_id'] = $data['owner_user_id'] ?? null;

        return $data;
    }

    public function attributes(): array
    {
        return ['name' => 'tên việc', 'day_of_month' => 'ngày trong tháng', 'remind_before_days' => 'số ngày nhắc trước', 'target_route' => 'trang đích', 'branch_id' => 'chi nhánh'];
    }
}
