<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Theme;
use App\Models\User;
use App\Services\Theme\AppearanceService;
use App\Services\Theme\ThemeResolverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AppearanceSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->admin = User::factory()->create();
        $this->admin->givePermissionTo(Permission::firstOrCreate(['name' => 'manage-settings']));
        app(ThemeResolverService::class)->clearCache();
    }

    public function test_saved_surfaces_render_independently_and_are_audited(): void
    {
        $settings = [
            'appearance_cards' => 'glass',
            'appearance_sidebar' => 'solid',
            'appearance_topbar' => 'glass',
            'appearance_background' => 'noel',
        ];
        $this->actingAs($this->admin)->from(route('settings.index'))
            ->post(route('settings.update'), ['settings' => $settings])
            ->assertRedirect(route('settings.index'))->assertSessionHasNoErrors();

        foreach ($settings as $key => $value) {
            $this->assertDatabaseHas('settings', compact('key', 'value'));
        }
        $this->assertDatabaseHas('activity_log', [
            'description' => 'updated_settings', 'causer_id' => $this->admin->id,
        ]);
        $this->get(route('settings.index'))->assertOk()
            ->assertSee('data-cards="glass"', false)
            ->assertSee('data-sidebar="solid"', false)
            ->assertSee('data-topbar="glass"', false)
            ->assertSee('assets/images/themes/noel-background.png', false);
    }

    public function test_invalid_appearance_options_do_not_write_any_settings(): void
    {
        foreach (['cards', 'sidebar', 'topbar', 'background'] as $field) {
            $this->actingAs($this->admin)->post(route('settings.update'), ['settings' => [
                'appearance_' . $field => 'invalid', 'company_name' => 'Must not save',
            ]])->assertSessionHasErrors('settings.appearance_' . $field);
        }
        $this->assertDatabaseMissing('settings', ['key' => 'company_name']);
    }

    public function test_staff_cannot_change_global_appearance(): void
    {
        $this->actingAs(User::factory()->create())->post(route('settings.update'), [
            'settings' => ['appearance_cards' => 'glass'],
        ])->assertForbidden();
        $this->assertDatabaseMissing('settings', ['key' => 'appearance_cards']);
    }

    public function test_guest_cannot_change_global_appearance(): void
    {
        $this->post(route('settings.update'), ['settings' => ['appearance_cards' => 'glass']])
            ->assertRedirect(route('login'));
    }

    public function test_automatic_background_follows_active_theme_and_falls_back_after_it_ends(): void
    {
        Setting::setValue('appearance_background', 'holiday');
        $theme = Theme::create([
            'name' => 'Noel', 'slug' => 'noel', 'level' => 2, 'priority' => 100,
            'status' => 'active', 'scope' => ['dashboard_greeting'],
            'start_at' => now()->subDay(), 'end_at' => now()->addDay(), 'config' => [],
        ]);
        $this->actingAs($this->admin)->get(route('settings.index'))->assertOk()
            ->assertSee('assets/images/themes/noel-background.png', false);

        $theme->update(['status' => 'paused']);
        app(ThemeResolverService::class)->clearCache();
        $this->get(route('settings.index'))->assertOk()->assertDontSee('--appearance-image: url(', false);
    }

    public function test_color_mode_preserves_default_surfaces_without_a_background_image(): void
    {
        $appearance = app(AppearanceService::class)->resolve(['id' => 1, 'slug' => 'noel']);
        $this->assertSame('theme', $appearance['cards']);
        $this->assertSame('theme', $appearance['sidebar']);
        $this->assertSame('theme', $appearance['topbar']);
        $this->assertNull($appearance['background']);
    }

    public function test_automatic_background_supports_existing_artwork_and_rejects_unsafe_or_missing_paths(): void
    {
        Setting::setValue('appearance_background', 'holiday');
        $service = app(AppearanceService::class);
        $theme = ['id' => 1, 'slug' => 'custom-event', 'visual' => [
            'banners' => ['dashboard_horizontal' => 'assets/images/themes/tet-dashboard-banner.jpg'],
        ]];
        $this->assertSame('assets/images/themes/tet-dashboard-banner.jpg', $service->resolve($theme)['background']);

        foreach (["https://example.com/a.jpg');color:red;/*", '../private.png', 'assets/images/themes/missing.png'] as $path) {
            $theme['visual']['pageBackground'] = $path;
            $this->assertNull($service->resolve($theme)['background']);
        }
    }

    public function test_all_fixed_background_presets_exist(): void
    {
        foreach (AppearanceService::BACKGROUNDS as $background) {
            $this->assertFileExists(public_path($background['path']));
        }
    }
}
