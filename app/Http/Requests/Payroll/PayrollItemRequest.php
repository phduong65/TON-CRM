<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;

/** Nhập tay số tiền một khoản. Khoản nhóm khấu trừ bắt buộc ghi chú (kiểm trong service vì cần biết nhóm). */
class PayrollItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            "amount" => ["required", "integer", "min:0", "max:99999999999"],
            "note" => ["nullable", "string", "max:500"],
            "_modal" => ["nullable", "string", "max:100"],
        ];
    }

    public function attributes(): array
    {
        return ["amount" => "số tiền", "note" => "ghi chú"];
    }
}
