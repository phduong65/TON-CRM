<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class HrResignationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('edit-hr-profiles') ?? false;
    }

    public function rules(): array
    {
        return ['reason' => 'required|string|max:500'];
    }
}
