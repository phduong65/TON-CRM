<?php

namespace App\Http\Requests;

use App\Services\Theme\AppearanceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user?->can('manage-settings')) {
            return false;
        }

        // Key tích hợp đánh giá khách chỉ người có manage-review-settings được sửa (admin) — chặn toàn bộ request, không đổi gì.
        foreach (array_keys((array) $this->input('settings', [])) as $key) {
            $key = (string) $key;
            // Cột settings.key trên MySQL dùng collation _ci (bỏ qua hoa/thường, dấu, dấu cách cuối) nên 'REVIEW_X'
            // hay 'rèview_x' sẽ khớp dòng review_x. Chỉ nhận key chữ thường ASCII [a-z0-9_.] (mọi key hợp lệ hiện có
            // đều dạng này); key lạ bị từ chối cả request, rồi mới so tiền tố trên key đã hợp lệ.
            if (strlen($key) > 100 || preg_match('/^[a-z0-9_.]+\z/', $key) !== 1) { // \z: không cho xuống dòng cuối; tối đa 100 ký tự
                return false;
            }
            if ((str_starts_with($key, 'review_') || str_starts_with($key, 'integration_')) && ! $user->can('manage-review-settings')) {
                return false;
            }
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'settings' => 'required|array',
            'settings.*' => 'nullable|string|max:255',
            'settings.overtime_full_time_enabled' => 'nullable|in:0,1',
            'settings.hr_required_profile_fields' => ['nullable', 'regex:/^(?:(?:date_of_birth|address|emergency_phone|emergency_name)(?:,(?:date_of_birth|address|emergency_phone|emergency_name))*)?$/'],
            'settings.appearance_cards' => ['sometimes', 'required', Rule::in(['theme', 'solid', 'glass'])],
            'settings.appearance_sidebar' => ['sometimes', 'required', Rule::in(['theme', 'solid', 'glass'])],
            'settings.appearance_topbar' => ['sometimes', 'required', Rule::in(['theme', 'solid', 'glass'])],
            'settings.appearance_background' => ['sometimes', 'required', Rule::in([
                'color', 'holiday', ...array_keys(AppearanceService::BACKGROUNDS),
            ])],
        ];
    }
}
