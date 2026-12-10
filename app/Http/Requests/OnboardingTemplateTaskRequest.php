<?php

namespace App\Http\Requests;

use App\Models\OnboardingTemplateTask;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OnboardingTemplateTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-onboarding-templates') ?? false;
    }

    public function rules(): array
    {
        return [
            'phase' => ['required', Rule::in(array_keys(OnboardingTemplateTask::PHASES))],
            'title' => 'required|string|max:200',
            'description' => 'nullable|string|max:2000',
            'assignee_role' => ['required', Rule::in(array_keys(OnboardingTemplateTask::ASSIGNEE_ROLES))],
            'due_anchor' => ['required', Rule::in(array_keys(OnboardingTemplateTask::DUE_ANCHORS))],
            'due_offset_days' => 'required|integer|min:-60|max:365',
            'is_required' => 'nullable|boolean',
            'action_route' => ['nullable', 'string', 'max:100', Rule::in(array_keys(OnboardingTemplateTask::actionRoutes()))],
            'sort_order' => 'nullable|integer|min:0|max:100000',
            '_modal' => 'nullable|string|max:100',
            '_task_id' => 'nullable|integer',
        ];
    }

    public function attributes(): array
    {
        return ['phase' => 'giai đoạn', 'title' => 'tên việc', 'assignee_role' => 'người phụ trách', 'due_anchor' => 'mốc tính hạn', 'due_offset_days' => 'số ngày so với mốc', 'action_route' => 'nút hành động'];
    }

    public function payload(): array
    {
        return [
            'phase' => $this->input('phase'), 'title' => trim((string) $this->input('title')), 'description' => $this->filled('description') ? trim((string) $this->input('description')) : null,
            'assignee_role' => $this->input('assignee_role'), 'due_anchor' => $this->input('due_anchor'), 'due_offset_days' => (int) $this->input('due_offset_days'),
            'is_required' => $this->boolean('is_required'), 'action_route' => $this->filled('action_route') ? $this->input('action_route') : null,
            'sort_order' => $this->filled('sort_order') ? (int) $this->input('sort_order') : null,
        ];
    }
}
