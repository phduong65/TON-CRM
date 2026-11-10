<?php

namespace Database\Seeders;

use App\Models\Theme;
use App\Services\Theme\ThemeResolverService;
use Illuminate\Database\Seeder;

/**
 * Run independently with: php artisan db:seed --class=ChristmasThemeSeeder --force
 * Deploy public/assets/images/themes/noel-*.webp together with this seeder.
 */
class ChristmasThemeSeeder extends Seeder
{
    public function run(): void
    {
        $theme = Theme::firstOrNew(['slug' => 'noel']);
        $data = $this->theme();

        // Keep a schedule already configured by an admin when refreshing artwork and colors.
        if ($theme->exists) {
            unset($data['status'], $data['start_at'], $data['end_at']);
        }

        $theme->fill($data)->save();

        app(ThemeResolverService::class)->clearCache();
    }

    public function theme(): array
    {
        return [
            'name' => 'Giáng sinh / Noel',
            'slug' => 'noel',
            'level' => 2,
            'status' => 'scheduled',
            'priority' => 80,
            'timezone' => 'Asia/Ho_Chi_Minh',
            'start_at' => '2026-12-15 00:00:00',
            'end_at' => '2026-12-26 23:59:59',
            'scope' => ['login', 'app_header', 'dashboard_greeting', 'notification'],
            'config' => [
                'colors' => [
                    'accent' => '#8f0500',
                    'accentSecondary' => '#044529',
                    'accentContrast' => '#fffbe9',
                    'bgTint' => '#fffbe9',
                    'bannerBg' => '#044529',
                    'badgeBg' => '#ffecc5',
                    'badgeText' => '#562400',
                    'highlight' => '#ffecc5',
                ],
                'content' => [
                    'icon' => '🎄',
                    'badgeTag' => 'Mùa lễ hội · TON Capital',
                    'mobileTag' => 'Giáng sinh an lành',
                    'loginGreeting' => '🎄 Giáng sinh an lành',
                    'loginSubtitle' => 'Chúc bạn và gia đình một mùa Giáng sinh ấm áp, bình an và nhiều niềm vui.',
                    'dashboardGreeting' => '🎄 Giáng sinh an lành, :name!',
                    'dashboardSubtitle' => 'Cảm ơn bạn đã đồng hành cùng đội ngũ trong suốt năm qua. Chúc một mùa lễ thật ấm áp!',
                    'pill1Title' => 'Mùa Giáng Sinh',
                    'pill1Sub' => 'An lành · Ấm áp',
                    'pill2Title' => 'Ca Làm Cuối Năm',
                    'pill3Title' => 'Ghi Nhận Nỗ Lực',
                    'trustLine' => 'Hệ thống nội bộ TON Capital · Giáng sinh an lành',
                ],
                'visual' => [
                    'banners' => [
                        'dashboard_horizontal' => 'assets/images/themes/noel-dashboard-banner.webp',
                        'login_hero_desktop' => 'assets/images/themes/noel-login-hero.webp',
                        'login_banner_mobile' => 'assets/images/themes/noel-login-mobile.webp',
                    ],
                    'decorations' => ['pine-branch', 'holly-berries'],
                    'background' => 'default',
                    'animation' => ['enabled' => false, 'preset' => 'none', 'reducedMotion' => 'static'],
                ],
                'settings' => ['maxDecorationCoverage' => 0.15, 'allowPrimaryCtaOverride' => false],
            ],
        ];
    }
}
