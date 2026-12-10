<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;

/** Lý do mở lại bản đã duyệt (dùng chung cơ cấu nhân sự và bảng lương 6c). Quyền kiểm ở route và controller. */
class ReopenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
            '_modal' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return ['reason' => 'lý do mở lại'];
    }
}
