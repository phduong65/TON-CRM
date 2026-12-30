<?php

namespace Tests\Feature;

use App\Models\Theme;
use App\Services\Theme\ThemeResolverService;
use App\Support\HolidayScene;
use App\Support\LoginCatScene;
use Database\Seeders\ChristmasThemeSeeder;
use Database\Seeders\HolidayThemeArtworkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class HolidaySceneLoginTest extends TestCase
{
    use RefreshDatabase;

    private function loginPage(Theme $theme, string $view = 'auth.login'): string
    {
        return view($view, [
            'activeTheme' => app(ThemeResolverService::class)->preview($theme),
            'errors'      => new ViewErrorBag(),
        ])->render();
    }

    public function test_every_holiday_login_uses_the_cat_with_its_own_props(): void
    {
        $this->seed(HolidayThemeArtworkSeeder::class);
        $this->seed(ChristmasThemeSeeder::class);

        foreach (Theme::where('slug', '!=', 'default')->get() as $theme) {
            $html = $this->loginPage($theme);

            $this->assertContains($theme->slug, LoginCatScene::FESTIVALS);
            $this->assertStringContainsString('data-festival="' . $theme->slug . '"', $html);
            $this->assertStringContainsString('id="sceneClock"', $html);
            foreach (['newYearCountdown', 'Hệ thống nội bộ', 'Dừng hình'] as $gone) {
                $this->assertStringNotContainsString($gone, $html);
            }
            preg_match('/<h1>(.*?)<\/h1>/s', $html, $heading);
            $this->assertMatchesRegularExpression('/^[\p{L}\p{N}]/u', $heading[1], 'Lời chào không mở đầu bằng emoji');
            $this->assertStringContainsString('id="loginForm"', $html);
            $this->assertStringNotContainsString('data-login-scene', $html, $theme->slug);
        }
    }

    public function test_festival_list_matches_the_scenes_in_javascript(): void
    {
        $js = file_get_contents(public_path('js/login-meo/festival.js'));
        $js = substr($js, strpos($js, 'export const FESTIVALS'));
        preg_match_all("/^  '?([a-z0-9-]+)'?: \{/m", $js, $m);

        $this->assertEqualsCanonicalizing(LoginCatScene::FESTIVALS, $m[1]);
    }

    public function test_every_engine_module_is_versioned(): void
    {
        $files = array_map(fn ($f) => basename($f, '.js'), glob(public_path('js/login-meo/*.js')));

        $this->assertEqualsCanonicalizing(array_diff($files, ['form']), LoginCatScene::MODULES);
    }

    public function test_login_page_loads_nothing_from_other_sites(): void
    {
        $html = $this->get(route('login'))->assertOk()->getContent();

        preg_match_all('/(?:src|href)="(https?:\/\/[^"]+)"/', $html, $m);
        foreach ($m[1] as $url) {
            $this->assertStringStartsWith(url('/'), $url);
        }
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
    }

    public function test_other_account_pages_keep_the_holiday_banner(): void
    {
        $this->seed(HolidayThemeArtworkSeeder::class);
        $this->seed(ChristmasThemeSeeder::class);

        $html = $this->loginPage(Theme::where('slug', 'noel')->firstOrFail(), 'auth.passwords.email');

        $this->assertStringContainsString('data-login-scene="noel-login-hero"', $html);
        $this->assertSame(1, substr_count($html, 'js/holiday-scene/engine.js'));
    }

    public function test_each_listed_banner_has_its_motion_map_and_file(): void
    {
        $js = file_get_contents(public_path('js/holiday-scene/scenes.js'));
        preg_match_all("/^    '([a-z0-9-]+)': \{/m", $js, $m);

        $this->assertEqualsCanonicalizing(array_keys(HolidayScene::FOCUS), $m[1]);
        foreach (array_keys(HolidayScene::FOCUS) as $name) {
            $this->assertFileExists(public_path("assets/images/themes/{$name}.webp"));
        }
    }

    public function test_custom_artwork_stays_a_plain_picture_on_other_account_pages(): void
    {
        $this->seed(HolidayThemeArtworkSeeder::class);
        $theme = Theme::where('slug', 'tet-nguyen-dan')->firstOrFail();
        $config = $theme->config;
        $config['visual']['banners']['login_hero_desktop'] = 'assets/images/themes/tet-login-hero.jpg';
        $config['visual']['banners']['login_banner_mobile'] = 'assets/images/themes/tet-login-mobile.jpg';
        $theme->update(['config' => $config]);

        $html = $this->loginPage($theme->fresh(), 'auth.passwords.email');

        $this->assertStringNotContainsString('data-login-scene', $html);
        $this->assertStringNotContainsString('js/login-scene.js', $html);
        $this->assertStringContainsString('tet-login-hero.jpg', $html);
    }

    public function test_default_theme_uses_the_everyday_cat(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('data-festival=""', false)
            ->assertDontSee('data-login-scene', false)
            ->assertDontSee('js/login-scene.js', false);
    }
}
