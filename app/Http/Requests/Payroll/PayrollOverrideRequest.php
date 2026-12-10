<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;

/** Ghi đè một trường đầu vào của dòng lương: trường trong whitelist, lý do bắt buộc. */
class PayrollOverrideRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            "field" => ["required", "string", \Illuminate\Validation\Rule::in(array_keys(\App\Models\PayrollLine::OVERRIDABLE))],
            "value" => ["required", "numeric", "min:0"],
            "reason" => ["required", "string", "max:500"],
            "_modal" => ["nullable", "string", "max:100"],
        ];
    }

    public function attributes(): array
    {
        return ["field" => "trường", "value" => "giá trị", "reason" => "lý do"];
    }
}
