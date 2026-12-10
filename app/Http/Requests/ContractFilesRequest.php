<?php

namespace App\Http\Requests;

use App\Rules\ContractFileType;
use Illuminate\Foundation\Http\FormRequest;

class ContractFilesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-employee-contracts') ?? false;
    }

    public function rules(): array
    {
        return ['files' => 'required|array|min:1|max:10', 'files.*' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,docx,xlsx,xls', 'extensions:pdf,jpg,jpeg,png,docx,xlsx,xls', 'max:10240', new ContractFileType]];
    }

    public function after(): array
    {
        return [function ($validator) {
            $total = collect($this->file('files', []))->filter()->sum(fn ($file) => $file->getSize() ?: 0);
            if ($total > 50 * 1024 * 1024) {
                $validator->errors()->add('files', 'Tổng dung lượng mỗi lần tải lên không được vượt quá 50 MB.');
            }
        }];
    }
}
