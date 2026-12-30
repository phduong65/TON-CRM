<?php

namespace App\Support;

/**
 * Hiệu ứng động ở trang đăng nhập, dựng trên chính ảnh banner của từng ngày lễ.
 * Chuyển động gắn với toạ độ trong ảnh (public/js/holiday-scene/scenes.js), nên chỉ bật
 * khi theme dùng đúng ảnh đã đo; admin chọn ảnh khác thì hiện ảnh đó như thường.
 */
class HolidayScene
{
    public const SCRIPTS = ['scenes', 'engine'];

    /** Tên ảnh => điểm giữ lại khi khung cắt ảnh (phần trăm ngang, dọc). */
    public const FOCUS = [
        'quoc-khanh-2-9-3d-banner'        => [100, 50],
        'phu-nu-viet-nam-20-10-3d-banner' => [100, 50],
        'halloween-3d-banner'             => [100, 50],
        'sinh-nhat-ton-capital-3d-banner' => [100, 50],
        'tet-nguyen-dan-3d-banner'        => [100, 50],
        'quoc-te-phu-nu-8-3-3d-banner'    => [100, 50],
        'giai-phong-30-4-3d-banner'       => [100, 50],
        'quoc-te-lao-dong-1-5-3d-banner'  => [100, 50],
        'noel-login-hero'                 => [50, 45],
        'noel-login-mobile'               => [90, 50],
    ];

    /** @return array{name: string, image: string, focus: array{int, int}}|null */
    public static function for(?array $theme, string $slot): ?array
    {
        $image = $theme['visual']['banners'][$slot] ?? null;
        $name = $image ? pathinfo($image, PATHINFO_FILENAME) : '';

        if (!isset(self::FOCUS[$name]) || $image !== "assets/images/themes/{$name}.webp" || !file_exists(public_path($image))) {
            return null;
        }

        return ['name' => $name, 'image' => $image, 'focus' => self::FOCUS[$name]];
    }
}
