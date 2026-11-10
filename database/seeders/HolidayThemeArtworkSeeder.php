<?php

namespace Database\Seeders;

use App\Models\Theme;
use App\Services\Theme\ThemeResolverService;
use Illuminate\Database\Seeder;

/**
 * Adds the 3D artwork and complete color palettes for non-Christmas celebrations.
 * Existing schedules and colors selected in the admin remain intact.
 */
class HolidayThemeArtworkSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->themes() as $slug => $definition) {
            $theme = Theme::firstOrNew(['slug' => $slug]);
            $config = $theme->config ?? [];
            $palette = $definition['colors'];
            $currentColors = $config['colors'] ?? [];

            // Earlier seeders used transparent as a placeholder before page tints existed.
            if (($currentColors['bgTint'] ?? null) === 'transparent') {
                unset($currentColors['bgTint']);
            }

            $config['colors'] = array_replace($palette, $currentColors);
            $config['content'] = array_replace($definition['content'], $config['content'] ?? []);
            $config['visual'] = array_replace($config['visual'] ?? [], [
                'banners' => [
                    'dashboard_horizontal' => $this->bannerPath($slug),
                    'login_hero_desktop' => $this->bannerPath($slug),
                    'login_banner_mobile' => $this->bannerPath($slug),
                ],
            ]);

            if (!$theme->exists) {
                $theme->fill($definition['theme'] + [
                    'slug' => $slug,
                    'scope' => ['login', 'app_header', 'dashboard_greeting', 'notification'],
                    'timezone' => 'Asia/Ho_Chi_Minh',
                ]);
            }

            $theme->config = $config;
            $theme->save();
        }

        app(ThemeResolverService::class)->clearCache();
    }

    private function bannerPath(string $slug): string
    {
        return "assets/images/themes/{$slug}-3d-banner.webp";
    }

    public function themes(): array
    {
        return [
            'tet-duong-lich' => [
                'theme' => [
                    'name' => 'Tết Dương lịch',
                    'level' => 2,
                    'status' => 'scheduled',
                    'priority' => 82,
                    'start_at' => '2026-12-29 00:00:00',
                    'end_at' => '2027-01-02 23:59:59',
                ],
                'colors' => $this->palette('#244A8F', '#C99A42', '#FFFFFF', '#EEF4FF', '#101C3C', '#F7E7BD', '#29223E', '#F4C977'),
                'content' => [
                    'icon' => '🎆',
                    'badgeTag' => 'Đón năm mới · TON Capital',
                    'mobileTag' => 'Tết Dương lịch',
                    'loginGreeting' => '🎆 Chúc mừng năm mới',
                    'loginSubtitle' => 'Chúc bạn một khởi đầu mới nhiều niềm vui và thành công!',
                    'dashboardGreeting' => '🎆 Chúc mừng năm mới, :name!',
                    'dashboardSubtitle' => 'Cùng chào đón năm mới với nhiều năng lượng và những mục tiêu mới.',
                    'trustLine' => 'Hệ thống nội bộ TON Capital · Chào năm mới',
                ],
            ],
            'tet-nguyen-dan' => [
                'theme' => ['name' => 'Tết Nguyên Đán', 'level' => 2, 'status' => 'scheduled', 'priority' => 90, 'start_at' => '2027-01-20 00:00:00', 'end_at' => '2027-02-15 23:59:59'],
                'colors' => $this->palette('#B91C1C', '#D9A435', '#FFFFFF', '#FFF7ED', '#6B0612', '#FDE68A', '#5B1608', '#FFE3A0'),
                'content' => ['icon' => '🧧', 'badgeTag' => 'Mừng xuân · TON Capital', 'dashboardSubtitle' => 'Tết sum vầy, cùng khởi đầu một năm mới an khang và thịnh vượng.'],
            ],
            'quoc-khanh-2-9' => [
                'theme' => ['name' => 'Quốc khánh 2/9', 'level' => 2, 'status' => 'scheduled', 'priority' => 100, 'start_at' => '2026-08-25 00:00:00', 'end_at' => '2026-09-10 23:59:59'],
                'colors' => $this->palette('#C62026', '#E6B743', '#FFFFFF', '#FFF8ED', '#73161D', '#FCE8A4', '#632019', '#FFE59B'),
                'content' => ['icon' => '🇻🇳', 'badgeTag' => 'Tự hào Việt Nam · TON Capital', 'dashboardSubtitle' => 'Cùng chào mừng Quốc khánh và tinh thần đoàn kết Việt Nam.'],
            ],
            'quoc-te-phu-nu-8-3' => [
                'theme' => ['name' => 'Quốc tế Phụ nữ 8/3', 'level' => 1, 'status' => 'scheduled', 'priority' => 70, 'start_at' => '2027-03-01 00:00:00', 'end_at' => '2027-03-10 23:59:59'],
                'colors' => $this->palette('#B83280', '#8E5ACB', '#FFFFFF', '#FFF2F8', '#552052', '#FAD5EA', '#552052', '#FFD7E9'),
                'content' => ['icon' => '🌸', 'badgeTag' => 'Ngày Quốc tế Phụ nữ · TON Capital', 'dashboardSubtitle' => 'Chúc các chị em luôn rạng rỡ, hạnh phúc và thành công.'],
            ],
            'giai-phong-30-4' => [
                'theme' => ['name' => 'Giải phóng miền Nam 30/4', 'level' => 1, 'status' => 'scheduled', 'priority' => 75, 'start_at' => '2027-04-25 00:00:00', 'end_at' => '2027-04-30 23:59:59'],
                'colors' => $this->palette('#B91C1C', '#D9A441', '#FFFFFF', '#FFF7ED', '#671A1A', '#FBE5A3', '#5B2214', '#FFE6A3'),
                'content' => ['icon' => '🇻🇳', 'badgeTag' => 'Ngày thống nhất · TON Capital', 'dashboardSubtitle' => 'Tự hào ngày non sông nối liền một dải.'],
            ],
            'quoc-te-lao-dong-1-5' => [
                'theme' => ['name' => 'Quốc tế Lao động 1/5', 'level' => 1, 'status' => 'scheduled', 'priority' => 72, 'start_at' => '2027-05-01 00:00:00', 'end_at' => '2027-05-02 23:59:59'],
                'colors' => $this->palette('#A85A12', '#176B68', '#FFFFFF', '#FFF7E8', '#173C44', '#F7DBAA', '#473018', '#FFE1A1'),
                'content' => ['icon' => '🛠️', 'badgeTag' => 'Tôn vinh người lao động', 'dashboardSubtitle' => 'Cảm ơn sự tận tâm của mỗi thành viên trong đội ngũ.'],
            ],
            'sinh-nhat-ton-capital' => [
                'theme' => ['name' => 'Sinh nhật TON Capital', 'level' => 3, 'status' => 'scheduled', 'priority' => 80, 'start_at' => '2026-11-01 00:00:00', 'end_at' => '2026-11-03 23:59:59'],
                'colors' => $this->palette('#3154B8', '#8C71C8', '#FFFFFF', '#F1F3FF', '#192A61', '#F5D79E', '#3D3155', '#FFE2A1'),
                'content' => ['icon' => '🎉', 'badgeTag' => 'Sinh nhật TON Capital', 'dashboardSubtitle' => 'Cùng nhìn lại hành trình đã qua và chúc mừng chặng đường phía trước.'],
            ],
            'phu-nu-viet-nam-20-10' => [
                'theme' => ['name' => 'Phụ nữ Việt Nam 20/10', 'level' => 2, 'status' => 'scheduled', 'priority' => 70, 'start_at' => '2026-10-15 00:00:00', 'end_at' => '2026-10-21 23:59:59'],
                'colors' => $this->palette('#BE3A74', '#D885A9', '#FFFFFF', '#FFF2F7', '#682345', '#FAD6E3', '#682345', '#FFE0EC'),
                'content' => ['icon' => '💐', 'badgeTag' => 'Tôn vinh phái đẹp · TON Capital', 'dashboardSubtitle' => 'Gửi những bông hoa đẹp nhất tới các chị em TON Capital.'],
            ],
            'halloween' => [
                'theme' => ['name' => 'Halloween', 'level' => 2, 'status' => 'scheduled', 'priority' => 85, 'start_at' => '2026-10-24 00:00:00', 'end_at' => '2026-10-31 23:59:59'],
                'colors' => $this->palette('#C65A19', '#8052B8', '#FFFFFF', '#FFF6ED', '#211432', '#FFC985', '#3A1D35', '#FFCB8F'),
                'content' => ['icon' => '🎃', 'badgeTag' => 'Trick or Treat · TON Capital', 'dashboardSubtitle' => 'Chúc cả nhà một mùa Halloween vui vẻ và nhiều điều bất ngờ.'],
            ],
        ];
    }

    private function palette(
        string $accent,
        string $secondary,
        string $contrast,
        string $tint,
        string $banner,
        string $badge,
        string $badgeText,
        string $highlight
    ): array {
        return [
            'accent' => $accent,
            'accentSecondary' => $secondary,
            'accentContrast' => $contrast,
            'bgTint' => $tint,
            'bannerBg' => $banner,
            'badgeBg' => $badge,
            'badgeText' => $badgeText,
            'highlight' => $highlight,
        ];
    }
}
