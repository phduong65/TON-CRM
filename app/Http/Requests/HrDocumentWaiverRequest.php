<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HrDocumentWaiverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('edit-hr-profiles') ?? false;
    }

    public function rules(): array
    {
        return [
            'employee_id' => 'required|integer|exists:employees,id',
            'document_type_id' => ['required', 'integer', Rule::exists('employee_document_types', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'reason' => 'required|string|max:500',
        ];
    }

    public function attributes(): array
    {
        return ['employee_id' => 'nhân viên', 'document_type_id' => 'loại giấy tờ', 'reason' => 'lý do miễn'];
    }
}
