<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssetRenewRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('renewal_cost')) {
            $this->merge(['renewal_cost' => AssetRequest::normalizeMoney($this->input('renewal_cost'))]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->can('edit-assets') ?? false;
    }

    public function rules(): array
    {
        return [
            'renewal_cost' => 'nullable|numeric|min:0|max:9999999999999',
            'note' => 'nullable|string|max:500',
            '_modal' => 'nullable|string|max:100',
        ];
    }
}
