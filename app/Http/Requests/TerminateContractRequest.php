<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TerminateContractRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-employee-contracts') ?? false;
    }

    public function rules(): array
    {
        return ['terminated_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$this->route('contract')->starts_on->format('Y-m-d')],
            'termination_reason' => 'required|string|max:500'];
    }
}
