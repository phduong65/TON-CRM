<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssetCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('edit-assets') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:100',
            'type' => 'required|in:physical,digital',
            'branch_id' => 'nullable|integer|exists:branches,id,deleted_at,NULL',
            'default_useful_life_months' => 'nullable|integer|min:1|max:600',
            'sort_order' => 'nullable|integer|min:0|max:100000',
            'is_active' => 'nullable|boolean',
            '_modal' => 'nullable|string|max:100',
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'tên nhóm', 'type' => 'loại', 'branch_id' => 'chi nhánh', 'default_useful_life_months' => 'thời gian sử dụng mặc định'];
    }

    public function payload(): array
    {
        $data = collect($this->validated())->except(['_modal'])->all() + ['branch_id' => null, 'default_useful_life_months' => null];
        $data['is_active'] = $this->boolean('is_active');
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }
}
