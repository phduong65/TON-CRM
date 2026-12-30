<?php

namespace Tests\Feature;

use App\Models\Theme;
use App\Services\Theme\ThemeResolverService;
use App\Support\NewYearSaigonScene;
use Database\Seeders\HolidayThemeArtworkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class NewYearSaigonLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(HolidayThemeArtworkSeeder::class);
        app(ThemeResolverService::class)->clearCache();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function loginAt(string $time)
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Ho_Chi_Minh'));
        app(ThemeResolverService::class)->clearCache();

        return $this->get(route('login'))->assertOk();
    }

    public function test_solar_new_year_login_shows_the_new_year_cat_and_countdown(): void
    {
        $this->loginAt('2026-12-30 10:00:00')
            ->assertSee('data-festival="tet-duong-lich"', false)
            ->assertSee('id="newYearCountdown" class="countdown" data-year="2027"', false)
            ->assertSee('id="loginForm"', false)
            ->assertSee('name="_token"', false);
    }

    public function test_after_midnight_the_scene_still_welcomes_the_same_year(): void
    {
        $this->loginAt('2027-01-01 08:00:00')->assertSee('data-festival="tet-duong-lich"', false)
            ->assertSee('data-year="2027"', false);
    }

    public function test_scene_disappears_when_the_theme_ends(): void
    {
        $this->loginAt('2027-01-03 00:00:01')
            ->assertDontSee('data-festival="tet-duong-lich"', false)
            ->assertDontSee('newYearCountdown', false);
    }

    public function test_lunar_new_year_uses_its_own_scene(): void
    {
        $this->loginAt('2027-01-25 10:00:00')
            ->assertSee('data-festival="tet-nguyen-dan"', false)
            ->assertDontSee('newYearCountdown', false);
    }

    public function test_other_account_pages_keep_the_saigon_scene(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-30 10:00:00', 'Asia/Ho_Chi_Minh'));
        app(ThemeResolverService::class)->clearCache();

        $response = $this->get(route('password.request'))->assertOk()->assertSee('data-login-scene="new-year-saigon"', false);
        foreach (NewYearSaigonScene::SCRIPTS as $script) {
            $response->assertSee("js/new-year-saigon/{$script}.js", false);
        }
    }

    public function test_login_page_offers_no_sign_in_method_that_does_not_work(): void
    {
        $this->loginAt('2026-12-30 10:00:00')
            ->assertDontSee('Tiếp tục với Google')
            ->assertSee(route('password.request'), false)
            ->assertSee('Liên hệ HR');
    }

    public function test_failed_login_ties_the_message_to_the_field(): void
    {
        $this->from(route('login'))->followingRedirects()
            ->post(route('login'), ['email' => 'khong-co@example.test', 'password' => 'sai-mat-khau'])
            ->assertOk()
            ->assertSee('aria-describedby="emailError"', false)
            ->assertSee('id="emailError"', false)
            ->assertSee('value="khong-co@example.test"', false);
    }
}
