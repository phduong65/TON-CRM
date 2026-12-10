<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Xem trước HTML chưa lưu của trình soạn. Quyền chi nhánh/nhân viên kiểm tra trong controller. */
class ContractPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-employee-contracts') ?? false;
    }

    public function rules(): array
    {
        return ['html' => 'required|string|max:'.ContractTemplateRequest::MAX_HTML,
            'template_id' => 'nullable|integer', 'branch_id' => 'nullable|integer',
            'contract_id' => 'nullable|integer', 'employee_id' => 'nullable|integer',
            'blank' => 'nullable|boolean'];
    }
}
