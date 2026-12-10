<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssetReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('assign-assets') ?? false;
    }

    public function rules(): array
    {
        return [
            'employee_id' => 'required|integer|exists:employees,id',
            'assignment_ids' => 'required|array|min:1|max:50',
            'assignment_ids.*' => 'integer|distinct',
            'returned_on' => 'required|date|before_or_equal:today',
            'condition_in' => 'required|string|max:50',
            'conditions' => 'nullable|array|max:50',
            'conditions.*' => 'nullable|string|max:50',
            'percentages' => 'nullable|array|max:50',
            'percentages.*' => 'nullable|integer|between:0,100',
            'descriptions' => 'nullable|array|max:50',
            'descriptions.*' => 'nullable|string|max:500',
            'photos' => 'nullable|array|max:50',
            'photos.*' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'print_after' => 'nullable|boolean',
            'status_after' => 'required|in:stock,repair,lost',
            'note' => 'nullable|string|max:500',
            '_modal' => 'nullable|string|max:100',
        ];
    }

    public function attributes(): array
    {
        return ['employee_id' => 'nhân viên', 'assignment_ids' => 'tài sản thu hồi', 'returned_on' => 'ngày thu hồi', 'condition_in' => 'tình trạng lúc thu hồi', 'status_after' => 'trạng thái sau thu hồi'];
    }
}
