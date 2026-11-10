<?php

namespace Tests\Feature;

use App\Models\Theme;
use App\Services\Theme\ThemeResolverService;
use Carbon\Carbon;
use Database\Seeders\ChristmasThemeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChristmasThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_christmas_seeder_is_idempotent_and_references_available_banners(): void
    {
        $this->seed(ChristmasThemeSeeder::class);
        $this->seed(ChristmasThemeSeeder::class);

        $this->assertSame(1, Theme::where('slug', 'noel')->count());

        $theme = Theme::where('slug', 'noel')->firstOrFail();
        $this->assertSame('#8f0500', $theme->config['colors']['accent']);
        $this->assertSame('#044529', $theme->config['colors']['accentSecondary']);
        $this->assertSame('#fffbe9', $theme->config['colors']['bgTint']);
        $this->assertSame('#562400', $theme->config['colors']['badgeText']);

        foreach ($theme->config['visual']['banners'] as $path) {
            $this->assertFileExists(public_path($path));
        }
    }

    public function test_christmas_theme_resolves_only_during_its_scheduled_window(): void
    {
        $this->seed(ChristmasThemeSeeder::class);
        $resolver = app(ThemeResolverService::class);

        $before = $resolver->resolve('login', Carbon::parse('2026-12-14 12:00:00', 'Asia/Ho_Chi_Minh'));
        $during = $resolver->resolve('login', Carbon::parse('2026-12-24 12:00:00', 'Asia/Ho_Chi_Minh'));
        $after = $resolver->resolve('login', Carbon::parse('2026-12-27 12:00:00', 'Asia/Ho_Chi_Minh'));

        $this->assertSame('default', $before['slug']);
        $this->assertSame('noel', $during['slug']);
        $this->assertSame('default', $after['slug']);
        $this->assertSame('assets/images/themes/noel-dashboard-banner.webp', $during['visual']['banners']['dashboard_horizontal']);
    }

    public function test_reseeding_preserves_existing_admin_schedule(): void
    {
        $theme = Theme::create([
            'name' => 'Giáng sinh / Noel',
            'slug' => 'noel',
            'level' => 2,
            'status' => 'active',
            'priority' => 80,
            'start_at' => '2026-11-02 10:00:00',
            'end_at' => '2026-12-26 09:59:00',
            'scope' => ['login', 'dashboard_greeting'],
            'config' => ['colors' => ['accent' => '#059669']],
        ]);

        $this->seed(ChristmasThemeSeeder::class);

        $theme->refresh();
        $this->assertSame('active', $theme->status);
        $this->assertSame('2026-11-02 10:00:00', $theme->start_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-26 09:59:00', $theme->end_at->format('Y-m-d H:i:s'));
        $this->assertSame('#8f0500', $theme->config['colors']['accent']);
        $this->assertSame('assets/images/themes/noel-login-hero.webp', $theme->config['visual']['banners']['login_hero_desktop']);
    }
}
