<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssetHandoverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('assign-assets') ?? false;
    }

    public function rules(): array
    {
        return [
            'employee_id' => 'required|integer|exists:employees,id,deleted_at,NULL',
            'asset_ids' => 'required|array|min:1|max:50',
            'asset_ids.*' => 'integer|distinct',
            'issued_on' => 'required|date|before_or_equal:today',
            'condition_out' => 'required|string|max:50',
            'note' => 'nullable|string|max:500',
            '_modal' => 'nullable|string|max:100',
        ];
    }

    public function attributes(): array
    {
        return ['employee_id' => 'nhân viên', 'asset_ids' => 'tài sản', 'issued_on' => 'ngày bàn giao', 'condition_out' => 'tình trạng lúc giao'];
    }
}
