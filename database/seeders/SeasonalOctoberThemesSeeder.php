<?php

namespace Database\Seeders;

use App\Models\Theme;
use Illuminate\Database\Seeder;

/**
 * Theme mùa lễ tháng 10: Phụ nữ Việt Nam 20/10 & Halloween.
 *
 * Chạy độc lập trên production (an toàn chạy lại — updateOrCreate theo slug):
 *   php artisan db:seed --class=SeasonalOctoberThemesSeeder --force
 *
 * Ảnh banner nằm ở public/assets/images/themes/{phu-nu-20-10,halloween}-*.svg — cần deploy kèm.
 * Sau khi seed, xoá cache theme: php artisan cache:clear
 */
class SeasonalOctoberThemesSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->themes() as $t) {
            Theme::updateOrCreate(['slug' => $t['slug']], $t);
        }
    }

    public function themes(): array
    {
        return [
            [
                'name'     => 'Phụ nữ Việt Nam 20/10',
                'slug'     => 'phu-nu-viet-nam-20-10',
                'level'    => 2,
                'status'   => 'scheduled',
                'priority' => 70,
                'timezone' => 'Asia/Ho_Chi_Minh',
                'start_at' => '2026-10-15 00:00:00',
                'end_at'   => '2026-10-21 23:59:59',
                'scope'    => ['login', 'app_header', 'dashboard_greeting', 'notification'],
                'config'   => [
                    'colors'   => [
                        'accent'          => '#DB2777',
                        'accentSecondary' => '#F9A8D4',
                        'accentContrast'  => '#FFFFFF',
                        'bgTint'          => '#FDF2F8',
                        'bannerBg'        => '#831843',
                        'badgeBg'         => '#FBCFE8',
                        'badgeText'       => '#831843',
                        'highlight'       => '#FBCFE8',
                    ],
                    'content'  => [
                        'icon'              => '💐',
                        'badgeTag'          => 'Tôn vinh phái đẹp · TON Capital',
                        'mobileTag'         => '20 tháng 10',
                        'loginGreeting'     => '💐 Chúc mừng Ngày Phụ nữ Việt Nam 20/10',
                        'loginSubtitle'     => 'Tri ân và chúc mừng phái đẹp TON Capital luôn xinh đẹp, hạnh phúc và tỏa sáng!',
                        'dashboardGreeting' => '💐 Chúc mừng 20/10, :name!',
                        'dashboardSubtitle' => 'Gửi những bông hoa đẹp nhất tới các chị em — cảm ơn vì đã luôn tận tâm và rạng rỡ mỗi ngày.',
                        'pill1Title'        => 'Chúc Mừng 20/10',
                        'pill1Sub'          => 'Xinh đẹp · Hạnh phúc · Tỏa sáng',
                        'pill2Title'        => 'Xếp Ca & Chấm Công',
                        'pill3Title'        => 'Vinh Danh Phái Đẹp',
                        'trustLine'         => 'Hệ thống nội bộ TON Capital · Mừng ngày Phụ nữ Việt Nam',
                    ],
                    'visual'   => [
                        'banners'     => [
                            'dashboard_horizontal' => 'assets/images/themes/phu-nu-20-10-dashboard-banner.svg',
                            'login_hero_desktop'   => 'assets/images/themes/phu-nu-20-10-login-hero.svg',
                            'login_banner_mobile'  => 'assets/images/themes/phu-nu-20-10-login-mobile.svg',
                        ],
                        'decorations' => ['delicate-floral'],
                        'background'  => 'default',
                        'animation'   => ['enabled' => false, 'preset' => 'none'],
                    ],
                    'settings' => ['maxDecorationCoverage' => 0.15, 'allowPrimaryCtaOverride' => false],
                ],
            ],
            [
                'name'     => 'Halloween',
                'slug'     => 'halloween',
                'level'    => 2,
                'status'   => 'scheduled',
                'priority' => 85,
                'timezone' => 'Asia/Ho_Chi_Minh',
                'start_at' => '2026-10-24 00:00:00',
                'end_at'   => '2026-10-31 23:59:59',
                'scope'    => ['login', 'app_header', 'dashboard_greeting', 'notification'],
                'config'   => [
                    'colors'   => [
                        'accent'          => '#EA580C',
                        'accentSecondary' => '#7C3AED',
                        'accentContrast'  => '#FFFFFF',
                        'bgTint'          => '#FFF7ED',
                        'bannerBg'        => '#1A0B2E',
                        'badgeBg'         => '#F97316',
                        'badgeText'       => '#1A0B2E',
                        'highlight'       => '#FDBA74',
                    ],
                    'content'  => [
                        'icon'              => '🎃',
                        'badgeTag'          => 'Trick or Treat · TON Capital',
                        'mobileTag'         => 'Trick or Treat 🦇',
                        'loginGreeting'     => '🎃 Happy Halloween!',
                        'loginSubtitle'     => 'Đêm hội hoá trang đã tới — chúc cả nhà một mùa Halloween thật vui, nhiều kẹo và không “bị hù”!',
                        'dashboardGreeting' => '🎃 Happy Halloween, :name!',
                        'dashboardSubtitle' => 'Trick or treat? Hoàn thành ca làm thật tốt để nhận “kẹo” điểm thưởng nhé 👻',
                        'pill1Title'        => 'Happy Halloween',
                        'pill1Sub'          => 'Trick or Treat 🍬',
                        'pill2Title'        => 'Ca Làm Đêm Hội',
                        'pill3Title'        => 'Săn Kẹo Điểm Thưởng',
                        'trustLine'         => 'Hệ thống nội bộ TON Capital · Happy Halloween 🦇',
                    ],
                    'visual'   => [
                        'banners'     => [
                            'dashboard_horizontal' => 'assets/images/themes/halloween-dashboard-banner.svg',
                            'login_hero_desktop'   => 'assets/images/themes/halloween-login-hero.svg',
                            'login_banner_mobile'  => 'assets/images/themes/halloween-login-mobile.svg',
                        ],
                        'decorations' => ['spider-web', 'flying-bats', 'jack-o-lantern'],
                        'background'  => 'default',
                        'animation'   => ['enabled' => true, 'preset' => 'flying-bats', 'reducedMotion' => 'static'],
                    ],
                    'settings' => ['maxDecorationCoverage' => 0.20, 'allowPrimaryCtaOverride' => false],
                ],
            ],
        ];
    }
}
