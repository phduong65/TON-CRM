<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ContractCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-employee-contracts') ?? false;
    }

    public function rules(): array
    {
        return ['branch_id' => 'required|integer|exists:branches,id,deleted_at,NULL',
            'company_name' => 'required|string|max:255', 'address' => 'nullable|string|max:1000',
            'tax_number' => 'nullable|string|max:100', 'representative' => 'nullable|string|max:255',
            'representative_title' => 'nullable|string|max:255', 'phone' => 'nullable|string|max:30',
            'work_location' => 'nullable|string|max:255', 'pay_day' => 'nullable|integer|between:1,31',
            'working_hours' => 'nullable|string|max:255'];
    }
}
