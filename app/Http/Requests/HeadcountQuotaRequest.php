<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class HeadcountQuotaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('edit-headcount') ?? false;
    }

    public function rules(): array
    {
        return ['headcount_quota' => 'required|integer|min:0|max:9999'];
    }

    public function attributes(): array
    {
        return ['headcount_quota' => 'định biên'];
    }
}
