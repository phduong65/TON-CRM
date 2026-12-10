<?php

namespace App\Services\Reviews;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Cấu hình tích hợp đánh giá khách. Đọc toàn bộ key `review_*` (+ integration_system_user_id) một lần,
 * cache vĩnh viễn; mọi chỗ lưu settings phải gọi ReviewSettings::forget().
 * Setting::getValue() không cache nên không dùng trực tiếp ở đường nóng.
 */
class ReviewSettings
{
    public const CACHE_KEY = 'review_settings';

    public const MODE_PER_REVIEW = 'per_review';
    public const MODE_PERCENT_WEEK = 'percent_week';
    public const MODE_PERCENT_MONTH = 'percent_month';
    public const REWARD_MODES = [self::MODE_PER_REVIEW, self::MODE_PERCENT_WEEK, self::MODE_PERCENT_MONTH];

    /** Giá trị mặc định (spec mục 4.7). Mảng/đối tượng lưu JSON trong settings.value. */
    public static function defaults(): array
    {
        return [
            'review_integration_enabled'  => '1',
            // Bật/tắt RIÊNG thưởng và phạt (công tắc tổng review_integration_enabled vẫn đứng trên).
            'review_reward_enabled'       => '1',
            'review_penalty_enabled'      => '1',
            // per_review = thưởng từng review tốt; percent_week|percent_month = thưởng cuối kỳ theo % review tốt.
            'review_reward_mode'          => 'per_review',
            'review_percent_min_reviews'  => '5',
            'review_percent_threshold'    => '80',
            'review_percent_reward_points' => '5',
            // Ngày (Y-m-d, múi giờ app) chế độ thưởng theo % bắt đầu có hiệu lực — do form cài đặt đặt mỗi lần chuyển sang/bật lại/đổi tuần<->tháng.
            // Chỉ kỳ có ngày bắt đầu >= ngày này mới được trao thưởng (kỳ chuyển đổi bị bỏ qua). Trống = không giới hạn.
            'review_percent_active_since' => null,
            'review_good_min_rating'      => '5',
            'review_good_points'          => '5',
            'review_bad_max_rating'       => '3',
            'review_bad_points'           => '10', // fallback khi thiếu sao trong review_bad_points_by_rating
            // Điểm trừ theo số sao (luật mới): 1★ -5, 2★ -3, 3★ -1.
            'review_bad_points_by_rating' => ['1' => 5, '2' => 3, '3' => 1],
            // service xử lý như food/drink: team ánh xạ theo (chi nhánh, lý do) đang trong ca | served_by (người PSS gửi sang).
            'review_service_penalty_mode' => 'team_on_shift',
            'review_shift_grace_minutes'  => '30',
            'review_unscheduled_open_hours' => '12', // log không gắn ca, chưa check-out: chỉ tính nếu check-in trong N giờ gần nhất
            'review_no_scan_points'       => '0',
            'review_no_scan_mode'         => 'none', // none|served_by|team
            'review_team_penalty_mode'    => 'each', // each|split|none
            'review_attribution_priority' => ['call_ack', 'most_served', 'closed_by', 'paid_by'],
            'review_tag_category_map'     => [
                'food_cold'      => 'food',
                'drink_issue'    => 'drink',
                'wrong_order'    => 'service',
                'staff_attitude' => 'service',
                'slow_serving'   => 'food',
                'unclean'        => 'ambience',
                'noisy'          => 'ambience',
                'price'          => null,
                'other'          => null,
            ],
            'review_unassigned_policy'    => 'hold', // hold|served_by
            'review_daily_penalty_cap'    => '20',
            'review_daily_reward_cap'     => '15',
            'integration_system_user_id'  => null,
            'review_go_live_at'           => null,
            // {reason => violation_id} và {good|monthly_avg => reward_type_id}: seeder ghi.
            'review_violation_map'        => [],
            'review_reward_type_map'      => [],
        ];
    }

    /** Các key lưu dạng JSON. */
    private const JSON_KEYS = [
        'review_attribution_priority',
        'review_bad_points_by_rating',
        'review_tag_category_map',
        'review_violation_map',
        'review_reward_type_map',
    ];

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string,mixed> */
    public function all(): array
    {
        // Cache lưu mảng đã giải mã → mọi instance dùng chung, forget() có hiệu lực ngay.
        return Cache::rememberForever(self::CACHE_KEY, function () {
            $stored = Setting::query()
                ->where('key', 'like', 'review_%')
                ->orWhere('key', 'integration_system_user_id')
                ->pluck('value', 'key')
                ->all();

            $out = self::defaults();
            foreach ($stored as $key => $value) {
                if (! array_key_exists($key, $out) || $value === null || $value === '') {
                    continue;
                }
                if (in_array($key, self::JSON_KEYS, true)) {
                    $decoded = json_decode((string) $value, true);
                    if (is_array($decoded)) {
                        $out[$key] = $decoded;
                    }
                } else {
                    $out[$key] = $value;
                }
            }

            return $out;
        });
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function int(string $key): int
    {
        return (int) $this->get($key, 0);
    }

    /** Điểm trừ cho review xấu theo số sao; thiếu sao → fallback review_bad_points. */
    public function badPointsFor(?int $rating): int
    {
        $map = (array) $this->get('review_bad_points_by_rating', []);
        if ($rating !== null && array_key_exists((string) $rating, $map) && is_numeric($map[(string) $rating])) {
            return max(0, (int) $map[(string) $rating]);
        }

        return max(0, $this->int('review_bad_points'));
    }

    public function rewardEnabled(): bool
    {
        return (string) $this->get('review_reward_enabled', '1') === '1';
    }

    public function penaltyEnabled(): bool
    {
        return (string) $this->get('review_penalty_enabled', '1') === '1';
    }

    /** per_review | percent_week | percent_month (giá trị lạ → per_review). */
    public function rewardMode(): string
    {
        $mode = (string) $this->get('review_reward_mode', self::MODE_PER_REVIEW);

        return in_array($mode, self::REWARD_MODES, true) ? $mode : self::MODE_PER_REVIEW;
    }

    /** Ngưỡng sao "xấu" hiệu lực: kẹp 1..3 vì chỉ có điểm phạt theo 1/2/3 sao (DB lưu 4-5 vẫn không phạt 4★). */
    public function badMaxRating(): int
    {
        return min(3, max(1, $this->int('review_bad_max_rating')));
    }

    public function percentActiveSince(): ?string
    {
        $v = (string) $this->get('review_percent_active_since', '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }

    public function isPercentMode(): bool
    {
        return $this->rewardMode() !== self::MODE_PER_REVIEW;
    }

    public function enabled(): bool
    {
        return (string) $this->get('review_integration_enabled', '1') === '1';
    }

    /** @return list<string> */
    public function attributionPriority(): array
    {
        return array_values(array_filter((array) $this->get('review_attribution_priority', []), 'is_string'));
    }

    /** @return array<string,?string> */
    public function tagCategoryMap(): array
    {
        return (array) $this->get('review_tag_category_map', []);
    }

    public function systemUserId(): ?int
    {
        $id = $this->get('integration_system_user_id');

        return $id === null || $id === '' ? null : (int) $id;
    }

    public function violationIdFor(string $reason): ?int
    {
        $map = (array) $this->get('review_violation_map', []);

        return isset($map[$reason]) ? (int) $map[$reason] : null;
    }

    public function rewardTypeId(string $key): ?int
    {
        $map = (array) $this->get('review_reward_type_map', []);

        return isset($map[$key]) ? (int) $map[$key] : null;
    }
}
