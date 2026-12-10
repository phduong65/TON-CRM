<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;

/** Chốt bảng lương; acknowledge_unverified là xác nhận chấp nhận dùng tham số chưa được xác nhận. */
class LockPayrollRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ["acknowledge_unverified" => ["nullable", "boolean"], "_modal" => ["nullable", "string", "max:100"]];
    }
}
