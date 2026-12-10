<?php

namespace App\Http\Requests\Payroll;

use App\Models\PayrollPayoutBatch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Lý do huỷ bảng chi lương. Quyền kiểm ở route và controller (theo chi nhánh). */
class VoidPayoutRequest extends FormRequest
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
            // Huỷ lô ĐÃ XUẤT file: có thể chi trùng nếu ngân hàng đã xử lý file, nên bắt xác nhận rõ (không chặn hẳn).
            'confirm_not_processed' => [Rule::when($this->batchWasExported(), ['accepted'])],
            '_modal' => ['nullable', 'string', 'max:100'],
        ];
    }

    private function batchWasExported(): bool
    {
        $batch = $this->route('batch');

        return $batch instanceof PayrollPayoutBatch && $batch->status === 'exported';
    }

    public function attributes(): array
    {
        return ['reason' => 'lý do huỷ', 'confirm_not_processed' => 'xác nhận ngân hàng chưa xử lý file'];
    }

    public function messages(): array
    {
        return ['confirm_not_processed.accepted' => 'Hãy tick xác nhận ngân hàng chưa xử lý file này trước khi huỷ bảng chi đã xuất.'];
    }
}
