<?php

namespace App\Support;

/** Cảnh mèo lưới ký hiệu ở trang đăng nhập: chọn cảnh lễ theo theme và gắn phiên bản cho các tệp. */
class LoginCatScene
{
    /** Slug theme có cảnh lễ riêng; phải khớp khoá trong public/js/login-meo/festival.js. */
    public const FESTIVALS = [
        'tet-duong-lich', 'tet-nguyen-dan', 'quoc-te-phu-nu-8-3', 'giai-phong-30-4', 'quoc-te-lao-dong-1-5',
        'quoc-khanh-2-9', 'phu-nu-viet-nam-20-10', 'halloween', 'noel', 'sinh-nhat-ton-capital',
    ];

    public const MODULES = [
        'cat', 'clock', 'coat', 'env', 'face', 'festival', 'landmarks', 'looks', 'notes', 'page', 'pixels', 'player', 'props', 'raster', 'renderer',
        'sky', 'story', 'touch', 'weather',
    ];

    /** Theme do admin tự tạo (slug khác) dùng cảnh ngày thường. */
    public static function festival(?array $theme): string
    {
        $slug = $theme['slug'] ?? '';

        return in_array($slug, self::FESTIVALS, true) ? $slug : '';
    }

    public static function asset(string $path): string
    {
        return asset($path) . '?v=' . @filemtime(public_path($path));
    }

    /** Import map gắn phiên bản cho từng module, để sau khi cập nhật trình duyệt không trộn tệp cũ với tệp mới. */
    public static function importMap(): array
    {
        $map = [];
        foreach (self::MODULES as $name) {
            $map[asset("js/login-meo/{$name}.js")] = self::asset("js/login-meo/{$name}.js");
        }

        return ['imports' => $map];
    }
}
