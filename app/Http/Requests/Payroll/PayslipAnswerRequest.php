<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;

/** HR trả lời câu hỏi phiếu lương. */
class PayslipAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ["answer" => ["required", "string", "min:2", "max:1000"], "_modal" => ["nullable", "string", "max:100"]];
    }

    public function attributes(): array
    {
        return ["answer" => "câu trả lời"];
    }
}
