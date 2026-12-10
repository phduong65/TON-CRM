<?php

namespace App\Http\Requests\Reviews;

use Illuminate\Foundation\Http\FormRequest;

class AssignCustomerReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        $review = $this->route('customerReview');

        return (bool) $this->user()?->can('manage-customer-reviews')
            && $review instanceof \App\Models\CustomerReview
            && app(\App\Services\Reviews\ReviewAccess::class)->canAccess($this->user(), $review); // chặn IDOR theo chi nhánh
    }

    protected function prepareForValidation(): void
    {
        foreach (['employee_ids', 'team_ids'] as $field) {
            if (is_array($this->input($field))) {
                $this->merge([$field => array_values(array_filter($this->input($field), fn ($value) => $value !== null && $value !== ''))]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'assignment_target' => ['nullable', 'in:employees,teams'],
            'employee_ids' => ['exclude_if:assignment_target,teams', 'required_without:team_ids', 'array', 'min:1', 'max:100'],
            'employee_ids.*' => ['integer', 'distinct', 'exists:employees,id'],
            'team_ids' => ['exclude_unless:assignment_target,teams', 'required_if:assignment_target,teams', 'array', 'min:1', 'max:100'],
            'team_ids.*' => ['integer', 'distinct', 'exists:teams,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'employee_ids.required_without' => 'Chọn ít nhất một nhân viên để gán.',
            'team_ids.required_if' => 'Chọn ít nhất một đội nhóm để gán.',
            'employee_ids.*.distinct' => 'Một nhân viên chỉ được chọn một lần.',
            'team_ids.*.distinct' => 'Một đội nhóm chỉ được chọn một lần.',
        ];
    }
}
