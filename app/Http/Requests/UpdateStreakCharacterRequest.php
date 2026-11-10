<?php

namespace App\Http\Requests;

use App\Services\AttendanceStreakTreeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStreakCharacterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->employee !== null;
    }

    public function rules(): array
    {
        return [
            'character' => ['required', 'string', Rule::in(array_keys(AttendanceStreakTreeService::CHARACTERS))],
        ];
    }
}
