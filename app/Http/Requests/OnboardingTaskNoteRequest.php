<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OnboardingTaskNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('complete-onboarding-tasks') ?? false;
    }

    public function rules(): array
    {
        return ['note' => 'nullable|string|max:1000'];
    }

    public function attributes(): array
    {
        return ['note' => 'ghi chú'];
    }
}
