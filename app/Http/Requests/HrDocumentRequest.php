<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HrDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-documents') ?? false;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:100', Rule::unique('documents')->ignore($this->route('document'))],
            'category_id' => 'nullable|integer|exists:document_categories,id',
            'title' => 'required|string|max:255', 'content' => 'nullable|string|max:30000',
            'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,docx,xlsx|max:10240',
            'target' => 'required|in:all,branch,team,position,employees',
            'target_ids' => 'nullable|array|max:1000', 'target_ids.*' => 'required|integer|min:1|distinct',
            'requires_acknowledgement' => 'required|boolean', 'effective_from' => 'required|date',
            'effective_to' => 'nullable|date|after_or_equal:effective_from',
            'due_on' => ['nullable', 'date', 'after_or_equal:effective_from',
                Rule::when($this->filled('effective_to'), 'before_or_equal:effective_to')],
        ];
    }
}
