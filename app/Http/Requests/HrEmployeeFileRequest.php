<?php

namespace App\Http\Requests;

use App\Models\EmployeeDocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class HrEmployeeFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('edit-hr-profiles') && $this->user()?->can('view-sensitive-employee-data');
    }

    public function rules(): array
    {
        return [
            'label' => 'required|string|max:255',
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,docx|max:10240',
            'document_type_id' => ['nullable', 'integer', Rule::exists('employee_document_types', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'expires_on' => 'nullable|date',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->has('document_type_id') || $validator->errors()->has('expires_on')) {
                return;
            }
            $typeId = $this->input('document_type_id');
            if ($typeId && ! $this->filled('expires_on') && EmployeeDocumentType::whereKey($typeId)->where('has_expiry', true)->exists()) {
                $validator->errors()->add('expires_on', 'Loại giấy tờ này có thời hạn, vui lòng nhập ngày hết hạn.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['document_type_id' => 'loại giấy tờ', 'expires_on' => 'ngày hết hạn'];
    }
}
