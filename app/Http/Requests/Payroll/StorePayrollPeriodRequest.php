<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;

/** Tạo kỳ lương. Quyền kiểm ở route và controller (theo chi nhánh). */
class StorePayrollPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            "branch_id" => ["required", "integer", "exists:branches,id"],
            "month" => ["required", "regex:/^\d{4}-(0[1-9]|1[0-2])$/"],
            "_modal" => ["nullable", "string", "max:100"],
        ];
    }

    public function attributes(): array
    {
        return ["branch_id" => "chi nhánh", "month" => "tháng"];
    }
}
