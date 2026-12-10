<?php

namespace App\Services\Theme;

use App\Models\Setting;

class AppearanceService
{
    public const BACKGROUNDS = [
        'noel' => ['label' => 'Giáng sinh / Noel', 'path' => 'assets/images/themes/noel-background.png'],
        'tet-nguyen-dan' => ['label' => 'Tết Nguyên đán', 'path' => 'assets/images/themes/tet-nguyen-dan-3d-banner.webp'],
        'tet-duong-lich' => ['label' => 'Tết Dương lịch', 'path' => 'assets/images/themes/tet-duong-lich-3d-banner.webp'],
        'quoc-khanh-2-9' => ['label' => 'Quốc khánh 2/9', 'path' => 'assets/images/themes/quoc-khanh-2-9-3d-banner.webp'],
        'giai-phong-30-4' => ['label' => 'Giải phóng 30/4', 'path' => 'assets/images/themes/giai-phong-30-4-3d-banner.webp'],
        'quoc-te-lao-dong-1-5' => ['label' => 'Quốc tế Lao động 1/5', 'path' => 'assets/images/themes/quoc-te-lao-dong-1-5-3d-banner.webp'],
        'quoc-te-phu-nu-8-3' => ['label' => 'Quốc tế Phụ nữ 8/3', 'path' => 'assets/images/themes/quoc-te-phu-nu-8-3-3d-banner.webp'],
        'phu-nu-viet-nam-20-10' => ['label' => 'Phụ nữ Việt Nam 20/10', 'path' => 'assets/images/themes/phu-nu-viet-nam-20-10-3d-banner.webp'],
        'halloween' => ['label' => 'Halloween', 'path' => 'assets/images/themes/halloween-3d-banner.webp'],
        'sinh-nhat-ton-capital' => ['label' => 'Sinh nhật TON Capital', 'path' => 'assets/images/themes/sinh-nhat-ton-capital-3d-banner.webp'],
    ];

    public function resolve(array $theme = []): array
    {
        $settings = Setting::whereIn('key', [
            'appearance_cards', 'appearance_sidebar', 'appearance_topbar', 'appearance_background',
        ])->pluck('value', 'key');

        $appearance = [];
        foreach (['cards', 'sidebar', 'topbar'] as $surface) {
            $value = $settings->get('appearance_' . $surface, 'theme');
            $appearance[$surface] = in_array($value, ['theme', 'solid', 'glass'], true) ? $value : 'theme';
        }

        $background = $settings->get('appearance_background', 'color');
        $path = null;
        if ($background === 'holiday' && !empty($theme['id']) && ($theme['slug'] ?? 'default') !== 'default') {
            $path = $theme['visual']['pageBackground']
                ?? self::BACKGROUNDS[$theme['slug']]['path']
                ?? $theme['visual']['banners']['dashboard_horizontal']
                ?? null;
        } elseif (isset(self::BACKGROUNDS[$background])) {
            $path = self::BACKGROUNDS[$background]['path'];
        }

        // Only bundled local artwork can enter a CSS URL, including theme configuration.
        $appearance['background'] = is_string($path)
            && preg_match('/\Aassets\/images\/themes\/[a-zA-Z0-9_-]+\.(?:webp|png|jpe?g|svg)\z/', $path)
            && is_file(public_path($path)) ? $path : null;

        return $appearance;
    }
}

