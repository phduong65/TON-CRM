<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class HrAnnouncementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-announcements') ?? false;
    }

    public function rules(): array
    {
        return [
            'title' => 'required|string|max:255', 'body' => 'required|string|max:10000',
            'body_html' => 'nullable|string|max:20000',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'target' => 'required|in:all,branch,team,position,employees',
            'target_ids' => 'nullable|array|max:1000', 'target_ids.*' => 'required|integer|min:1|distinct',
            'requires_acknowledgement' => 'required|boolean',
            'document_version_id' => 'nullable|integer|exists:document_versions,id',
            'scheduled_at' => 'nullable|date|after:now',
        ];
    }
}
