<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;

/** Nhập KPI, thưởng, tạm ứng từ Excel (tối đa 5MB). */
class PayrollImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ["file" => ["required_without:confirm", "nullable", "file", "mimes:xlsx", "max:5120"], "confirm" => ["nullable", "boolean"], "_modal" => ["nullable", "string", "max:100"]];
    }

    public function attributes(): array
    {
        return ["file" => "tệp Excel"];
    }
}
