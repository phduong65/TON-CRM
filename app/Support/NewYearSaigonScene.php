<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Cảnh pháo hoa Sài Gòn ở trang đăng nhập dịp Tết Dương lịch.
 * Chỉ thay ảnh mặc định của theme; admin đã chọn ảnh khác thì giữ ảnh đó.
 */
class NewYearSaigonScene
{
    public const SLUG = 'tet-duong-lich';
    public const REPLACES = 'assets/images/themes/tet-duong-lich-3d-banner.webp';
    public const POSTER = 'assets/images/themes/tet-duong-lich-saigon.webp';
    public const SCRIPTS = ['scene', 'fireworks', 'street', 'engine'];

    public static function replaces(?array $theme, string $slot): bool
    {
        return ($theme['slug'] ?? null) === self::SLUG
            && ($theme['visual']['banners'][$slot] ?? null) === self::REPLACES;
    }

    /** Năm đang đón: từ tháng 7 trở đi là năm sau, đầu năm là năm hiện tại. */
    public static function year(?array $theme): int
    {
        $at = Carbon::parse($theme['resolved_at'] ?? 'now')->setTimezone('Asia/Ho_Chi_Minh');

        return $at->month >= 7 ? $at->year + 1 : $at->year;
    }
}
