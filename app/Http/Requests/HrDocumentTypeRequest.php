<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HrDocumentTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-document-types') ?? false;
    }

    public function rules(): array
    {
        $current = $this->route('documentType');

        return [
            // Bản đã xoá mềm được bỏ qua ở bước kiểm tra; controller khôi phục bản đó nếu trùng mã.
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_\-]+$/',
                Rule::unique('employee_document_types', 'code')->whereNull('deleted_at')->ignore($current?->id)],
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
            'is_required' => 'nullable|boolean',
            'has_expiry' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'branch_id' => 'nullable|integer|exists:branches,id',
            'sort_order' => 'nullable|integer|min:0|max:100000',
            'applies_to' => 'nullable|array',
            'applies_to.employment_types' => 'nullable|array',
            'applies_to.employment_types.*' => 'in:full_time,part_time,probation,intern',
            'applies_to.is_office' => 'nullable|in:0,1',
            'applies_to.position_ids' => 'nullable|array',
            'applies_to.position_ids.*' => 'integer|exists:positions,id',
        ];
    }

    public function attributes(): array
    {
        return ['code' => 'mã', 'name' => 'tên giấy tờ', 'branch_id' => 'chi nhánh', 'sort_order' => 'thứ tự'];
    }

    /** Dữ liệu sẵn sàng ghi DB. */
    public function payload(): array
    {
        $rule = $this->validated('applies_to') ?? [];
        $types = array_values(array_unique($rule['employment_types'] ?? []));
        $positions = array_values(array_unique(array_map('intval', $rule['position_ids'] ?? [])));
        $isOffice = $rule['is_office'] ?? null;
        $isOffice = $isOffice === null || $isOffice === '' ? null : (bool) (int) $isOffice;
        $appliesTo = ($types || $positions || $isOffice !== null)
            ? ['employment_types' => $types, 'is_office' => $isOffice, 'position_ids' => $positions]
            : null;

        return [
            'code' => strtoupper($this->validated('code')),
            'name' => $this->validated('name'),
            'description' => $this->validated('description'),
            'is_required' => $this->boolean('is_required'),
            'has_expiry' => $this->boolean('has_expiry'),
            'is_active' => $this->boolean('is_active'),
            'branch_id' => $this->validated('branch_id'),
            'sort_order' => (int) ($this->validated('sort_order') ?? 0),
            'applies_to' => $appliesTo,
        ];
    }
}
