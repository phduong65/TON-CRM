<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OnboardingTemplateRequest extends FormRequest
{
    public const EMPLOYMENT_TYPES = ['full_time' => 'Toàn thời gian', 'part_time' => 'Bán thời gian', 'probation' => 'Thử việc', 'intern' => 'Thực tập'];

    public function authorize(): bool
    {
        return $this->user()?->can('manage-onboarding-templates') ?? false;
    }

    public function rules(): array
    {
        $template = $this->route('template');

        return [
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_\-\.]+$/', Rule::unique('onboarding_templates', 'code')->ignore($template?->id)],
            'name' => 'required|string|max:150',
            'branch_id' => 'nullable|integer|exists:branches,id,deleted_at,NULL',
            'scope' => 'nullable|array',
            'scope.team_ids' => 'nullable|array',
            'scope.team_ids.*' => 'integer|exists:teams,id',
            'scope.position_ids' => 'nullable|array',
            'scope.position_ids.*' => 'integer|exists:positions,id',
            'scope.employment_types' => 'nullable|array',
            'scope.employment_types.*' => Rule::in(array_keys(self::EMPLOYMENT_TYPES)),
            'is_active' => 'nullable|boolean',
            'auto_start' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0|max:100000',
            '_modal' => 'nullable|string|max:100',
            '_template_id' => 'nullable|integer',
        ];
    }

    public function attributes(): array
    {
        return ['code' => 'mã mẫu', 'name' => 'tên mẫu', 'branch_id' => 'chi nhánh', 'scope.team_ids' => 'phòng ban', 'scope.position_ids' => 'chức danh', 'scope.employment_types' => 'loại lao động'];
    }

    public function messages(): array
    {
        return ['code.regex' => 'Mã mẫu chỉ gồm chữ không dấu, số, gạch ngang, gạch dưới và dấu chấm.', 'code.unique' => 'Mã mẫu đã tồn tại (kể cả mẫu đã xoá).'];
    }

    public function payload(): array
    {
        $scope = [];
        foreach (['team_ids', 'position_ids', 'employment_types'] as $key) {
            $values = array_values(array_unique((array) $this->input("scope.{$key}", [])));
            if ($values) {
                $scope[$key] = $key === 'employment_types' ? array_map('strval', $values) : array_map('intval', $values);
            }
        }

        return [
            'code' => trim((string) $this->input('code')), 'name' => trim((string) $this->input('name')),
            'branch_id' => $this->filled('branch_id') ? (int) $this->input('branch_id') : null,
            'scope' => $scope ?: null, 'is_active' => $this->boolean('is_active'), 'auto_start' => $this->boolean('auto_start'),
            'sort_order' => (int) $this->input('sort_order', 0),
        ];
    }
}
