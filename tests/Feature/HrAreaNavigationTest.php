<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Navigation\SidebarMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class HrAreaNavigationTest extends TestCase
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

    /** Người dùng có quyền chi tiết VÀ cổng khu vực Nhân sự (cấp tường minh). */
    private function hrUserWith(array $permissions): User
    {
        return $this->grantHrAccess($this->userWith($permissions));
    }

    private function bothAreasUser(): User
    {
        return $this->hrUserWith(['view-holidays', 'view-payroll', 'view-penalties', 'view-violations']);
    }

    public function test_hr_route_shows_hr_groups_and_hides_discipline_groups(): void
    {
        $user = $this->bothAreasUser();

        $response = $this->actingAs($user)->get(route('holidays.index'))->assertOk();

        $response->assertSee('data-group="payroll"', false);
        $response->assertDontSee('data-group="discipline"', false);
        $response->assertDontSee('data-group="catalog"', false);
    }

    public function test_discipline_route_hides_payroll_group(): void
    {
        $user = $this->bothAreasUser();

        $response = $this->actingAs($user)->get(route('penalties.index'))->assertOk();

        $response->assertSee('data-group="discipline"', false);
        $response->assertDontSee('data-group="payroll"', false);
    }

    public function test_area_switcher_shown_with_current_area_highlighted(): void
    {
        $user = $this->bothAreasUser();

        $this->actingAs($user)->get(route('holidays.index'))
            ->assertSee('sidebar-area-switch', false)
            ->assertSee('Nhân sự &amp; Lương', false)
            ->assertSee('aria-current="true"', false);
    }

    public function test_area_switcher_hidden_when_user_sees_only_one_area(): void
    {
        $user = $this->userWith(['view-penalties']);

        $this->actingAs($user)->get(route('penalties.index'))->assertOk()
            ->assertDontSee('sidebar-area-switch', false);
    }

    public function test_route_outside_menu_keeps_last_area_from_session(): void
    {
        $user = $this->bothAreasUser();

        $this->actingAs($user)->get(route('holidays.index'))->assertOk();
        $this->get(route('profile.show'))->assertOk()
            ->assertSee('data-group="payroll"', false)
            ->assertDontSee('data-group="discipline"', false);

        $this->get(route('penalties.index'))->assertOk();
        $this->get(route('profile.show'))->assertOk()
            ->assertSee('data-group="discipline"', false)
            ->assertDontSee('data-group="payroll"', false);
    }

    public function test_auxiliary_route_is_area_neutral_and_keeps_current_area(): void
    {
        $user = $this->bothAreasUser();

        $this->actingAs($user)->get(route('holidays.index'))->assertOk();
        $this->get(route('notifications.index'))->assertOk()
            ->assertSee('data-group="payroll"', false)
            ->assertDontSee('data-group="discipline"', false);
        $this->assertNull(SidebarMenu::areaForRoute('notifications.index'));
        $this->assertNull(SidebarMenu::areaForRoute('policy.index'));
    }

    public function test_dashboard_sets_main_area_even_after_hr(): void
    {
        $user = $this->bothAreasUser();

        $this->actingAs($user)->get(route('holidays.index'))->assertOk();
        $this->get(route('dashboard'))->assertOk()
            ->assertSee('data-group="discipline"', false)
            ->assertSee('data-group="overview"', false)
            ->assertDontSee('data-group="payroll"', false);
        $this->assertSame('main', SidebarMenu::areaForRoute('dashboard'));
    }

    public function test_hr_home_redirects_to_hr_dashboard_for_dashboard_permission(): void
    {
        $user = $this->hrUserWith(['view-hr-dashboard', 'view-payroll']);

        $this->actingAs($user)->get(route('hr.home'))->assertRedirect(route('hr-dashboard.index'));
    }

    public function test_hr_home_redirects_to_first_visible_hr_item_otherwise(): void
    {
        $user = $this->hrUserWith(['view-payroll', 'view-holidays']);

        // Nhóm 'shifts' đứng trước 'payroll' trong definition → mục đầu tiên là Ngày nghỉ lễ.
        $this->actingAs($user)->get(route('hr.home'))->assertRedirect(route('holidays.index'));
    }

    public function test_hr_home_is_forbidden_without_any_hr_permission(): void
    {
        $user = $this->userWith(['view-penalties']);

        $this->actingAs($user)->get(route('hr.home'))->assertForbidden();
    }

    public function test_hr_home_requires_login(): void
    {
        $this->get(route('hr.home'))->assertRedirect(route('login'));
    }

    public function test_search_items_cover_both_areas(): void
    {
        $user = $this->bothAreasUser();

        $labels = SidebarMenu::searchItems($user)->pluck('label');

        $this->assertTrue($labels->contains('Bảng lương'));
        $this->assertTrue($labels->contains('Xử phạt'));
    }

    public function test_area_for_route_and_for_user_filtering(): void
    {
        $this->assertSame('hr', SidebarMenu::areaForRoute('payroll.index'));
        $this->assertSame('hr', SidebarMenu::areaForRoute('hr-dashboard.index'));
        $this->assertSame('main', SidebarMenu::areaForRoute('penalties.index'));
        $this->assertSame('main', SidebarMenu::areaForRoute('settings.index'));
        $this->assertNull(SidebarMenu::areaForRoute('profile.show'));
        $this->assertNull(SidebarMenu::areaForRoute(null));

        $user = $this->bothAreasUser();
        $hrKeys = collect(SidebarMenu::forUser($user, '', '', 'hr'))->pluck('key')->all();
        $mainKeys = collect(SidebarMenu::forUser($user, '', '', 'main'))->pluck('key')->all();

        $this->assertContains('payroll', $hrKeys);
        $this->assertNotContains('discipline', $hrKeys);
        $this->assertContains('discipline', $mainKeys);
        $this->assertNotContains('payroll', $mainKeys);
    }

    private function selfServiceUser(): User
    {
        return $this->userWith(['checkin-attendance', 'view-own-schedule']);
    }

    public function test_self_service_user_sees_mine_group_in_main_without_area_switcher(): void
    {
        $user = $this->selfServiceUser();
        $groups = SidebarMenu::forUser($user, '', '');

        $this->assertSame(['main'], SidebarMenu::areasOf($groups));

        $main = SidebarMenu::filterByArea($groups, 'main');
        $keys = collect($main)->pluck('key')->all();
        $this->assertSame(['overview', 'mine'], array_slice($keys, 0, 2));
        $mine = collect($main)->firstWhere('key', 'mine');
        $urls = collect($mine['items'])->pluck('url')->all();
        $this->assertContains(route('my-schedule.index'), $urls);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('data-group="mine"', false)
            ->assertDontSee('sidebar-area-switch', false);
    }

    public function test_hr_user_has_mine_in_main_and_items_kept_in_original_hr_group(): void
    {
        $user = $this->hrUserWith(['view-holidays', 'view-own-schedule', 'view-penalties']);
        $groups = SidebarMenu::forUser($user, '', '');

        $this->assertEqualsCanonicalizing(['main', 'hr'], SidebarMenu::areasOf($groups));

        $mainKeys = collect(SidebarMenu::filterByArea($groups, 'main'))->pluck('key')->all();
        $this->assertContains('mine', $mainKeys);

        $shifts = collect(SidebarMenu::filterByArea($groups, 'hr'))->firstWhere('key', 'shifts');
        $this->assertNotNull($shifts);
        $this->assertContains(route('my-schedule.index'), collect($shifts['items'])->pluck('url')->all());
        $this->assertNotContains('mine', collect(SidebarMenu::filterByArea($groups, 'hr'))->pluck('key')->all());
    }

    public function test_self_service_route_keeps_current_area(): void
    {
        $user = $this->hrUserWith(['view-holidays', 'view-own-schedule', 'view-penalties']);
        $this->assertNull(SidebarMenu::areaForRoute('my-schedule.index'));
        \App\Models\Employee::create(['code' => 'EMP-NAV', 'name' => 'Nav Test', 'user_id' => $user->id, 'is_active' => true]);

        $this->actingAs($user)->get(route('holidays.index'))->assertOk();
        $this->get(route('my-schedule.index'))->assertOk()
            ->assertSee('data-group="shifts"', false)
            ->assertDontSee('data-group="mine"', false)
            ->assertDontSee('data-group="discipline"', false);

        $this->get(route('penalties.index'))->assertOk();
        $this->get(route('my-schedule.index'))->assertOk()
            ->assertSee('data-group="mine"', false)
            ->assertDontSee('data-group="shifts"', false);
    }

    public function test_search_items_do_not_duplicate_self_service_entries(): void
    {
        $user = $this->userWith(['view-holidays', 'view-own-schedule', 'checkin-attendance']);
        $urls = SidebarMenu::searchItems($user)->pluck('url');

        $this->assertSame($urls->count(), $urls->unique()->count());
        $this->assertSame(1, $urls->filter(fn ($u) => $u === route('my-schedule.index'))->count());
    }

    public function test_staff_requests_and_annual_leave_are_in_mine_group_without_area_switcher(): void
    {
        $user = $this->userWith(['view-annual-leave', 'view-staff-requests']);
        $groups = SidebarMenu::forUser($user, '', '');

        $this->assertSame(['main'], SidebarMenu::areasOf($groups));

        $mine = collect(SidebarMenu::filterByArea($groups, 'main'))->firstWhere('key', 'mine');
        $this->assertNotNull($mine);
        $urls = collect($mine['items'])->pluck('url')->all();
        $this->assertContains(route('staff-requests.index'), $urls);
        $this->assertContains(route('annual-leave.index'), $urls);
    }

    public function test_user_without_access_hr_sees_no_hr_area_even_with_detailed_hr_permissions(): void
    {
        $user = $this->userWith(['view-holidays', 'view-payroll', 'view-own-schedule', 'view-penalties']);
        $groups = SidebarMenu::forUser($user, '', '');

        $this->assertSame(['main'], SidebarMenu::areasOf($groups));
        $this->assertNull(SidebarMenu::firstHrUrl($user));
        $keys = collect($groups)->pluck('key')->all();
        $this->assertNotContains('payroll', $keys);
        $this->assertNotContains('hr-overview', $keys);
        $this->actingAs($user)->get(route('holidays.index'))->assertForbidden();
    }
}
