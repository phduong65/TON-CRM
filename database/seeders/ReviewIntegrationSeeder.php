<?php

namespace Database\Seeders;

use App\Models\Regulation;
use App\Models\RewardType;
use App\Models\Setting;
use App\Models\User;
use App\Models\Violation;
use App\Services\Reviews\ReviewSettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Dữ liệu nền cho tích hợp đánh giá khách (PSS → n8n → P-CRM).
 * Idempotent: chạy lặp lại không lỗi, không ghi đè giá trị admin đã chỉnh trong settings
 * (gọi từ DatabaseSeeder và migration 2026_12_02_000005).
 */
class ReviewIntegrationSeeder extends Seeder
{
    public const SYSTEM_USER_EMAIL = 'integration-system@pcrm.invalid';
    public const REGULATION_NAME = 'Đánh giá khách hàng';

    /** reason => tên vi phạm hệ thống */
    public const VIOLATIONS = [
        'food'        => 'Đánh giá khách: Đồ ăn chưa đạt',
        'drink'       => 'Đánh giá khách: Đồ uống chưa đạt',
        'service'     => 'Đánh giá khách: Phục vụ chưa tốt',
        'ambience'    => 'Đánh giá khách: Không gian chưa tốt',
        'unspecified' => 'Đánh giá khách: Chưa rõ lý do',
        'no_scan'     => 'Khách không quét đánh giá',
    ];

    public const REWARD_TYPES = [
        'good'        => 'Khách đánh giá 5★',
        'monthly_avg' => 'Thưởng sao TB tháng',
    ];

    public function run(): void
    {
        // Tài khoản hệ thống: không đăng nhập được (inactive), không vai trò.
        $systemUser = User::firstOrCreate(
            ['email' => self::SYSTEM_USER_EMAIL],
            ['name' => 'Hệ thống tích hợp', 'password' => Str::random(64), 'status' => 'inactive']
        );

        // Tìm theo cờ is_system trước (quy chế có thể đã bị đổi tên trước khi có cờ), rồi mới theo tên.
        $regulation = (Schema::hasColumn('regulations', 'is_system') ? Regulation::where('is_system', true)->first() : null)
            ?? $this->regulationFromViolationMap()
            ?? Regulation::firstOrCreate(
                ['name' => self::REGULATION_NAME],
                ['description' => 'Quy định hệ thống cho điểm tự động từ đánh giá của khách (tích hợp PSS).', 'is_active' => true]
            );

        $hasSystemFlag = Schema::hasColumn('regulations', 'is_system') && Schema::hasColumn('violations', 'is_system');
        if ($hasSystemFlag) {
            $regulation->forceFill(['is_system' => true])->save();
        }

        $violationMap = [];
        foreach (self::VIOLATIONS as $reason => $name) {
            $violation = Violation::firstOrCreate(
                ['name' => $name, 'regulation_id' => $regulation->id],
                [
                    'description'     => 'Vi phạm hệ thống — tạo tự động từ đánh giá khách. Điểm trừ thực tế lấy từ cài đặt đánh giá.',
                    'severity'        => 'medium',
                    'penalty_type'    => 'points',
                    'points_deducted' => 10,
                    'money_deducted'  => 0,
                    'is_active'       => true,
                ]
            );
            if ($hasSystemFlag && ! $violation->is_system) {
                $violation->forceFill(['is_system' => true])->save();
            }
            $violationMap[$reason] = $violation->id;
        }

        $rewardTypeMap = [];
        foreach (self::REWARD_TYPES as $key => $name) {
            $type = RewardType::firstOrCreate(
                ['name' => $name],
                [
                    'description'    => 'Loại thưởng hệ thống — tạo tự động từ đánh giá khách.',
                    'default_points' => 5,
                    'is_active'      => true,
                    'created_by'     => $systemUser->id,
                ]
            );
            $rewardTypeMap[$key] = $type->id;
        }

        // Giá trị cố định do seeder quản lý (id có thể đổi nếu dữ liệu bị tạo lại).
        Setting::updateOrCreate(['key' => 'integration_system_user_id'], [
            'value' => (string) $systemUser->id, 'description' => 'ID tài khoản hệ thống cho tích hợp',
        ]);
        Setting::updateOrCreate(['key' => 'review_violation_map'], [
            'value' => json_encode($violationMap), 'description' => 'Lý do → ID vi phạm hệ thống (đánh giá khách)',
        ]);
        Setting::updateOrCreate(['key' => 'review_reward_type_map'], [
            'value' => json_encode($rewardTypeMap), 'description' => 'Khoá → ID loại thưởng hệ thống (đánh giá khách)',
        ]);

        // Mặc định có thể chỉnh: chỉ tạo khi chưa có.
        $skip = ['integration_system_user_id', 'review_violation_map', 'review_reward_type_map'];
        foreach (ReviewSettings::defaults() as $key => $value) {
            if (in_array($key, $skip, true)) {
                continue;
            }
            $stored = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value;
            Setting::firstOrCreate(['key' => $key], ['value' => $stored, 'description' => 'Tích hợp đánh giá khách: ' . $key]);
        }

        // Quyền
        $grants = [
            'view-customer-reviews'   => ['admin', 'director', 'manager', 'hr'],
            'manage-customer-reviews' => ['admin', 'manager'],
            'manage-review-settings'  => ['admin'],
            // Xem/huỷ/gán đánh giá của MỌI chi nhánh. Không tái dùng manage-hr-all-branches vì role `hr` có quyền đó,
            // trong khi hr/manager chỉ được thấy đánh giá chi nhánh của mình.
            'view-all-branch-customer-reviews' => ['admin', 'director'],
        ];
        foreach ($grants as $permission => $roles) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
            foreach ($roles as $roleName) {
                Role::where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
            }
        }

        ReviewSettings::forget();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /** Backfill: quy chế của các vi phạm trong review_violation_map (kể cả khi quy chế đã bị đổi tên). */
    private function regulationFromViolationMap(): ?Regulation
    {
        $raw = Setting::where('key', 'review_violation_map')->value('value');
        $ids = array_values(array_filter((array) json_decode((string) $raw, true), 'is_numeric'));
        if ($ids === []) {
            return null;
        }
        $regulationId = Violation::whereIn('id', $ids)->whereNotNull('regulation_id')->value('regulation_id');

        return $regulationId ? Regulation::find($regulationId) : null;
    }
}
