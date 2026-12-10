<?php

namespace App\Http\Requests\Reviews;

use App\Models\ReviewReasonTeamMapping;
use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Dùng cho cả tạo và sửa ánh xạ lý do → team theo chi nhánh. */
class ReviewReasonTeamMappingRequest extends FormRequest
{
    public const REASONS = ['food', 'drink', 'ambience', 'service'];

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage-review-settings');
    }

    public function rules(): array
    {
        return [
            'branch_id'       => ['required', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'reason_category' => ['required', Rule::in(self::REASONS)],
            'team_id'         => ['required', 'integer', Rule::exists('teams', 'id')->whereNull('deleted_at')->where('is_active', true)],
        ];
    }

    public function messages(): array
    {
        return [
            'branch_id.exists'   => 'Chi nhánh không tồn tại hoặc đã ngừng hoạt động.',
            'team_id.exists'     => 'Đội nhóm không tồn tại hoặc đã ngừng hoạt động.',
            'reason_category.in' => 'Chỉ ánh xạ được các lý do: đồ ăn, đồ uống, không gian, phục vụ.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $team = Team::find((int) $this->input('team_id'));
                if (! $team || (int) $team->branch_id !== (int) $this->input('branch_id')) {
                    $validator->errors()->add('team_id', 'Đội nhóm phải thuộc đúng chi nhánh đã chọn.');

                    return;
                }

                $current = $this->route('reviewReasonTeamMapping');
                $dup = ReviewReasonTeamMapping::where('branch_id', (int) $this->input('branch_id'))
                    ->where('reason_category', (string) $this->input('reason_category'))
                    ->when($current instanceof ReviewReasonTeamMapping, fn ($q) => $q->where('id', '!=', $current->id))
                    ->exists();
                if ($dup) {
                    $validator->errors()->add('reason_category', 'Chi nhánh này đã có ánh xạ cho lý do đó. Hãy sửa ánh xạ hiện có.');
                }
            },
        ];
    }
}
