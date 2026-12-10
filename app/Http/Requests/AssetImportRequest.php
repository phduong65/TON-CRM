<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssetImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create-assets') ?? false;
    }

    public function rules(): array
    {
        return ['file' => 'required|file|mimes:csv,txt,xlsx|max:5120', '_modal' => 'nullable|string|max:100'];
    }
}
