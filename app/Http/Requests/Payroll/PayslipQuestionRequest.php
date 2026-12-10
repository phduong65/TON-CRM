<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;

/** Nhân viên hỏi về phiếu lương của mình. */
class PayslipQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ["body" => ["required", "string", "min:5", "max:1000"], "_modal" => ["nullable", "string", "max:100"]];
    }

    public function attributes(): array
    {
        return ["body" => "câu hỏi"];
    }
}
