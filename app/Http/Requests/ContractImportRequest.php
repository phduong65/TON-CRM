<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ContractImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-employee-contracts') ?? false;
    }

    public function rules(): array
    {
        return ['file' => 'required|file|mimes:csv,txt,xlsx|max:5120'];
    }
}
