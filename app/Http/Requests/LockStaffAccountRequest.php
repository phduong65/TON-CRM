<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LockStaffAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('provision-staff-accounts') ?? false;
    }

    public function rules(): array
    {
        return ['reason' => 'nullable|string|max:500', '_modal' => 'nullable|string|max:100'];
    }
}
