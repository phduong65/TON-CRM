<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Navigation\SidebarMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SidebarRailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @param array<int,string> $permissions */
    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        foreach ($permissions as $name) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
        }

        return $user;
    }

    private function moduleKeys(User $user): array
    {
        return array_column(SidebarMenu::modules(SidebarMenu::forUser($user, '', '')), 'key');
    }

    public function test_staff_menu_hides_management_only_items_but_keeps_self_service(): void
    {
        $user = $this->userWith(['view-documents', 'view-announcements', 'view-employee-contracts', 'view-shift-schedules', 'view-own-schedule', 'view-penalties', 'view-rewards', 'view-appeals', 'view-reports']);
        $routes = collect(SidebarMenu::forUser($user, '', ''))->flatMap(fn ($group) => $group['items'])->pluck('key');

        $this->assertFalse($routes->contains('attendance-import.index'));
        $this->assertFalse($routes->contains('rewards.index'));
        foreach (['hr-documents.index', 'hr-announcements.index', 'my-schedule.index', 'shift-schedules.index', 'penalties.index', 'appeals.index', 'reports.index'] as $route) {
            $this->assertTrue($routes->contains($route), $route);
        }
    }

    public function test_management_items_remain_visible_with_relevant_permissions(): void
    {
        $user = $this->userWith(['view-rewards', 'create-rewards', 'import-attendance']);
        $routes = collect(SidebarMenu::forUser($user, '', ''))->flatMap(fn ($group) => $group['items'])->pluck('key');

        $this->assertTrue($routes->contains('rewards.index'));
        $this->assertTrue($routes->contains('attendance-import.index'));
    }

    public function test_user_with_hr_gate_gets_hr_module_right_after_overview(): void
    {
        $user = $this->grantHrAccess($this->userWith(['view-payroll', 'view-penalties', 'manage-settings']));

        $keys = $this->moduleKeys($user);

        $this->assertSame(['home', 'hr', 'discipline', 'system'], $keys);
    }

    public function test_self_service_items_live_in_mine_module_not_discipline(): void
    {
        $user = $this->userWith(['view-annual-leave', 'view-penalties']);

        $modules = collect(SidebarMenu::modules(SidebarMenu::forUser($user, '', '')))->keyBy('key');

        $this->assertTrue($modules->has('mine'));
        $mineRoutes = collect($modules['mine']['groups'][0]['items'])->pluck('key')->all();
        $this->assertContains('annual-leave.index', $mineRoutes);
        $discipline = collect($modules['discipline']['groups'])->flatMap(fn ($g) => $g['items'])->pluck('key')->all();
        $this->assertNotContains('annual-leave.index', $discipline);
    }

    public function test_shared_self_service_page_defaults_to_mine_module(): void
    {
        $user = $this->grantHrAccess($this->userWith(['view-payroll', 'view-annual-leave']));

        $this->actingAs($user)->get(route('annual-leave.index'))->assertOk();

        $this->assertSame('mine', session(SidebarMenu::MODULE_SESSION_KEY));
    }

    public function test_user_without_hr_admin_items_has_no_hr_module(): void
    {
        $user = $this->userWith(['view-annual-leave']);

        $this->assertNotContains('hr', $this->moduleKeys($user));
    }

    public function test_desktop_rail_renders_only_current_module_panel(): void
    {
        $user = $this->grantHrAccess($this->userWith(['view-holidays', 'view-payroll', 'view-penalties']));

        $html = $this->actingAs($user)->get(route('holidays.index'))->assertOk()->getContent();
        $desktop = substr($html, strpos($html, 'id="left-panel"'), strpos($html, 'id="mobile-panel-overlay"') - strpos($html, 'id="left-panel"'));

        $this->assertStringContainsString('data-module="hr"', $desktop);
        $this->assertStringContainsString('data-module-key="discipline"', $desktop);
        $this->assertMatchesRegularExpression('/data-module="hr"\s+aria-current="page"/', $desktop);
        $this->assertStringNotContainsString('data-group="discipline"', $desktop);
    }

    public function test_session_remembers_module_for_shared_self_service_page(): void
    {
        $user = $this->grantHrAccess($this->userWith(['view-payroll', 'view-annual-leave']));

        $this->actingAs($user)->get(route('payroll.index'))->assertOk();
        $this->assertSame('hr', session(SidebarMenu::MODULE_SESSION_KEY));

        // Phép năm nằm ở cả "Của tôi" lẫn Nhân sự: giữ module đã chọn thay vì nhảy sang "Của tôi".
        $this->get(route('annual-leave.index'))->assertOk();
        $this->assertSame('hr', session(SidebarMenu::MODULE_SESSION_KEY));
    }

    public function test_clicking_mine_module_overrides_remembered_hr_module(): void
    {
        $user = $this->grantHrAccess($this->userWith(['view-payroll', 'view-annual-leave']));

        $this->actingAs($user)->get(route('payroll.index'))->assertOk();
        $this->assertSame('hr', session(SidebarMenu::MODULE_SESSION_KEY));

        $mine = collect(SidebarMenu::modules(SidebarMenu::forUser($user)))->firstWhere('key', 'mine');
        $this->assertStringContainsString('nav=mine', $mine['url']);

        $this->get($mine['url'])->assertOk();
        $this->assertSame('mine', session(SidebarMenu::MODULE_SESSION_KEY));
    }
}
