<?php

namespace App\Http\Requests\Reviews;

use App\Models\User;
use App\Services\Reviews\ReviewSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validate chặt cài đặt tích hợp đánh giá khách. Request lỗi => KHÔNG ghi gì (tránh ép kiểu thành 0
 * làm tắt tính điểm âm thầm).
 */
class UpdateReviewSettingsRequest extends FormRequest
{
    public const REASONS = ['food', 'drink', 'service', 'ambience'];
    public const ROLES = ['call_ack', 'most_served', 'closed_by', 'paid_by'];

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage-review-settings');
    }

    protected function prepareForValidation(): void
    {
        $priority = array_values(array_filter((array) $this->input('review_attribution_priority', []), fn ($v) => $v !== null && $v !== ''));
        $this->merge(['review_attribution_priority' => $priority]);
    }

    public function rules(): array
    {
        return [
            'review_integration_enabled'  => ['required', 'in:0,1'],
            'review_good_min_rating'      => ['required', 'integer', 'between:1,5'],
            // Phạt chỉ theo từng sao 1/2/3 (review_bad_points_by_rating) nên ngưỡng "xấu" tối đa 3 sao — tránh sao 4 không có điểm.
            'review_bad_max_rating'       => ['required', 'integer', 'between:1,3'],
            'review_good_points'          => ['required', 'integer', 'between:0,100'],
            // Không còn trên form (chỉ là fallback ngầm); gửi lên thì vẫn validate.
            'review_bad_points'           => ['sometimes', 'integer', 'between:0,100'],
            'review_reward_enabled'       => ['sometimes', 'in:0,1'],
            'review_penalty_enabled'      => ['sometimes', 'in:0,1'],
            'review_reward_mode'          => ['sometimes', Rule::in(ReviewSettings::REWARD_MODES)],
            'review_percent_min_reviews'  => ['sometimes', 'integer', 'between:1,1000'],
            'review_percent_threshold'    => ['sometimes', 'integer', 'between:1,100'],
            'review_percent_reward_points' => ['sometimes', 'integer', 'between:0,100'],
            'review_no_scan_points'       => ['required', 'integer', 'between:0,100'],
            // Luật mới (sometimes: form cũ không gửi vẫn hợp lệ; đã gửi thì validate chặt).
            'review_bad_points_by_rating'   => ['sometimes', 'array'],
            'review_bad_points_by_rating.1' => ['required_with:review_bad_points_by_rating', 'integer', 'between:0,100'],
            'review_bad_points_by_rating.2' => ['required_with:review_bad_points_by_rating', 'integer', 'between:0,100'],
            'review_bad_points_by_rating.3' => ['required_with:review_bad_points_by_rating', 'integer', 'between:0,100'],
            'review_service_penalty_mode'   => ['sometimes', Rule::in(['team_on_shift', 'served_by'])],
            'review_shift_grace_minutes'    => ['sometimes', 'integer', 'between:0,240'],
            'review_unscheduled_open_hours' => ['sometimes', 'integer', 'between:1,48'],
            'review_no_scan_mode'         => ['required', Rule::in(['none', 'served_by', 'team'])],
            'review_team_penalty_mode'    => ['required', Rule::in(['each', 'split', 'none'])],
            'review_unassigned_policy'    => ['required', Rule::in(['hold', 'served_by'])],
            'review_daily_penalty_cap'    => ['required', 'integer', 'between:0,100000'],
            'review_daily_reward_cap'     => ['required', 'integer', 'between:0,100000'],
            'review_attribution_priority'   => ['required', 'array', 'min:1', 'max:4'],
            'review_attribution_priority.*' => ['string', 'distinct', Rule::in(self::ROLES)],
            'review_tag_category_map'     => ['required', 'string', 'max:5000', function (string $attribute, mixed $value, \Closure $fail) {
                $this->validateTagMap((string) $value, $fail);
            }],
            'review_go_live_at'           => ['nullable', 'date'],
            'integration_system_user_id'  => ['required', 'integer', Rule::exists('users', 'id')->where('status', 'inactive'), function (string $attribute, mixed $value, \Closure $fail) {
                $user = User::find((int) $value);
                if ($user && $user->roles()->exists()) {
                    $fail('Tài khoản hệ thống không được có vai trò (role) nào.');
                }
            }],
        ];
    }

    public function attributes(): array
    {
        return [
            'review_good_min_rating'     => 'số sao tối thiểu được coi là tốt',
            'review_bad_max_rating'      => 'số sao tối đa được coi là xấu',
            'review_good_points'         => 'điểm thưởng',
            'review_bad_points'          => 'điểm phạt',
            'review_reward_mode'         => 'chế độ thưởng',
            'review_percent_min_reviews' => 'số đánh giá tối thiểu trong kỳ',
            'review_percent_threshold'   => 'ngưỡng % đánh giá tốt',
            'review_percent_reward_points' => 'điểm thưởng theo %',
            'review_no_scan_points'      => 'điểm không quét',
            'review_daily_penalty_cap'   => 'trần phạt theo ngày',
            'review_daily_reward_cap'    => 'trần thưởng theo ngày',
            'review_attribution_priority' => 'thứ tự ưu tiên quy người',
            'review_tag_category_map'    => 'ánh xạ tag → lý do',
            'review_go_live_at'          => 'thời điểm go-live',
            'integration_system_user_id' => 'tài khoản hệ thống',
        ];
    }

    public function messages(): array
    {
        return [
            'integration_system_user_id.exists' => 'Tài khoản hệ thống phải tồn tại và ở trạng thái ngừng hoạt động (không đăng nhập được).',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $good = $this->input('review_good_min_rating');
                $bad = $this->input('review_bad_max_rating');
                if (is_numeric($good) && is_numeric($bad) && (int) $bad >= (int) $good) {
                    $validator->errors()->add('review_bad_max_rating', 'Số sao tối đa của đánh giá xấu phải nhỏ hơn số sao tối thiểu của đánh giá tốt.');
                }
            },
        ];
    }

    /** Giá trị đã chuẩn hoá sẵn để ghi vào settings (mảng → JSON). @return array<string,string> */
    public function settingValues(): array
    {
        $v = $this->validated();

        $map = json_decode((string) $v['review_tag_category_map'], true);
        $out = [
            'review_integration_enabled'  => (string) $v['review_integration_enabled'],
            'review_good_min_rating'      => (string) (int) $v['review_good_min_rating'],
            'review_bad_max_rating'       => (string) (int) $v['review_bad_max_rating'],
            'review_good_points'          => (string) (int) $v['review_good_points'],
            'review_no_scan_points'       => (string) (int) $v['review_no_scan_points'],
            'review_no_scan_mode'         => (string) $v['review_no_scan_mode'],
            'review_team_penalty_mode'    => (string) $v['review_team_penalty_mode'],
            'review_unassigned_policy'    => (string) $v['review_unassigned_policy'],
            'review_daily_penalty_cap'    => (string) (int) $v['review_daily_penalty_cap'],
            'review_daily_reward_cap'     => (string) (int) $v['review_daily_reward_cap'],
            'review_attribution_priority' => json_encode(array_values($v['review_attribution_priority']), JSON_UNESCAPED_UNICODE),
            'review_tag_category_map'     => json_encode((object) $map, JSON_UNESCAPED_UNICODE),
            'review_go_live_at'           => ! empty($v['review_go_live_at']) ? \Illuminate\Support\Carbon::parse($v['review_go_live_at'])->format('Y-m-d H:i:s') : '',
            'integration_system_user_id'  => (string) (int) $v['integration_system_user_id'],
        ];

        foreach (['review_bad_points', 'review_percent_min_reviews', 'review_percent_threshold', 'review_percent_reward_points'] as $intKey) {
            if (isset($v[$intKey])) {
                $out[$intKey] = (string) (int) $v[$intKey];
            }
        }
        foreach (['review_reward_enabled', 'review_penalty_enabled', 'review_reward_mode'] as $strKey) {
            if (isset($v[$strKey])) {
                $out[$strKey] = (string) $v[$strKey];
            }
        }

        if (isset($v['review_bad_points_by_rating'])) {
            $out['review_bad_points_by_rating'] = json_encode([
                '1' => (int) $v['review_bad_points_by_rating']['1'],
                '2' => (int) $v['review_bad_points_by_rating']['2'],
                '3' => (int) $v['review_bad_points_by_rating']['3'],
            ]);
        }
        if (isset($v['review_service_penalty_mode'])) {
            $out['review_service_penalty_mode'] = (string) $v['review_service_penalty_mode'];
        }
        if (isset($v['review_shift_grace_minutes'])) {
            $out['review_shift_grace_minutes'] = (string) (int) $v['review_shift_grace_minutes'];
        }

        if (isset($v['review_unscheduled_open_hours'])) {
            $out['review_unscheduled_open_hours'] = (string) (int) $v['review_unscheduled_open_hours'];
        }

        return $out;
    }

    private function validateTagMap(string $json, \Closure $fail): void
    {
        $decoded = json_decode($json, true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            $fail('Ánh xạ tag → lý do phải là JSON hợp lệ dạng {"tag":"lý_do"}.');

            return;
        }
        if ($decoded !== [] && array_is_list($decoded)) {
            $fail('Ánh xạ tag → lý do phải là đối tượng JSON {"tag":"lý_do"}, không phải danh sách.');

            return;
        }
        if (count($decoded) > 100) {
            $fail('Ánh xạ tag → lý do tối đa 100 mục.');

            return;
        }
        foreach ($decoded as $tag => $reason) {
            if (! is_string($tag) || $tag === '' || mb_strlen($tag) > 50) {
                $fail('Tên tag phải là chuỗi không rỗng, tối đa 50 ký tự.');

                return;
            }
            if ($reason !== null && ! (is_string($reason) && in_array($reason, self::REASONS, true))) {
                $fail("Lý do của tag \"{$tag}\" phải là null hoặc một trong: " . implode(', ', self::REASONS) . '.');

                return;
            }
        }
    }
}
