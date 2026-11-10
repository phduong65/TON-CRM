<?php

namespace Tests\Feature;

use App\Models\Theme;
use Database\Seeders\HolidayThemeArtworkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HolidayThemeArtworkTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_holiday_has_a_usable_3d_banner_and_complete_palette(): void
    {
        $this->seed(HolidayThemeArtworkSeeder::class);

        foreach ((new HolidayThemeArtworkSeeder())->themes() as $slug => $definition) {
            $theme = Theme::where('slug', $slug)->firstOrFail();
            $this->assertCount(8, $theme->config['colors']);

            foreach (['dashboard_horizontal', 'login_hero_desktop', 'login_banner_mobile'] as $slot) {
                $path = $theme->config['visual']['banners'][$slot];
                $this->assertFileExists(public_path($path));
            }
        }

        $solar = Theme::where('slug', 'tet-duong-lich')->firstOrFail();
        $lunar = Theme::where('slug', 'tet-nguyen-dan')->firstOrFail();
        $this->assertNotSame($solar->config['visual']['banners']['dashboard_horizontal'], $lunar->config['visual']['banners']['dashboard_horizontal']);
        $this->assertNotSame($solar->config['colors']['bannerBg'], $lunar->config['colors']['bannerBg']);
    }

    public function test_reseeding_preserves_an_admins_schedule_and_custom_color(): void
    {
        $this->seed(HolidayThemeArtworkSeeder::class);
        $theme = Theme::where('slug', 'tet-nguyen-dan')->firstOrFail();
        $config = $theme->config;
        $config['colors']['accent'] = '#123456';
        $theme->update(['status' => 'paused', 'start_at' => '2028-01-01 00:00:00', 'config' => $config]);

        $this->seed(HolidayThemeArtworkSeeder::class);

        $theme->refresh();
        $this->assertSame('paused', $theme->status);
        $this->assertSame('2028-01-01 00:00:00', $theme->start_at->format('Y-m-d H:i:s'));
        $this->assertSame('#123456', $theme->config['colors']['accent']);
    }
}
