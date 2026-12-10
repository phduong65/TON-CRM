<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ResolveHrTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('resolve-hr-inbox') ?? false;
    }

    public function rules(): array
    {
        return [
            'task_key' => 'required|string|max:191',
            'note' => 'nullable|string|max:1000',
        ];
    }

    public function attributes(): array
    {
        return ['task_key' => 'việc cần xử lý', 'note' => 'ghi chú'];
    }
}
