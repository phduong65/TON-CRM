<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Navigation\SidebarMenu;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;

/** Khu vực Tài sản tách khỏi Nhân sự: chỉ xét quyền *-assets, có mục riêng trên sidebar. */
class AssetAreaSeparationTest extends AssetTestCase
{
    /** @param array<int,string> $permissions */
    private function keeper(array $permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);
        $this->emp(['user_id' => $user->id]);

        return $user;
    }

    /** @return array<string, array<string,mixed>> */
    private function modules(User $user): array
    {
        return collect(SidebarMenu::modules(SidebarMenu::forUser($user, '', '')))->keyBy('key')->all();
    }

    public function test_every_asset_route_needs_an_asset_permission_and_not_access_hr(): void
    {
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            if (! preg_match('/\\\\Asset(s|Categories|Handovers|Documents)Controller@/', $route->getActionName())) {
                continue;
            }
            $checked++;
            $middleware = $route->gatherMiddleware();
            $this->assertContains('auth', $middleware, $route->getName());
            $this->assertNotContains('can:access-hr', $middleware, $route->getName());
            $this->assertNotEmpty(preg_grep('/^can:[a-z]+-assets$/', $middleware), $route->getName().' thiếu quyền tài sản');
        }
        $this->assertSame(16, $checked);
    }

    public function test_access_hr_without_view_assets_neither_sees_nor_opens_assets(): void
    {
        $user = $this->grantHrAccess(User::factory()->create());

        $this->assertArrayNotHasKey('assets', $this->modules($user));
        $this->actingAs($user)->get(route('assets.index'))->assertForbidden();
    }

    public function test_asset_only_user_sees_own_branch_and_no_hr_module(): void
    {
        $this->asset(['name' => 'Máy chi nhánh A']);
        $other = $this->asset(['name' => 'Máy chi nhánh B', 'branch_id' => $this->branchB->id]);
        $user = $this->keeper(['view-assets']);

        $modules = $this->modules($user);
        $this->assertArrayHasKey('assets', $modules);
        $this->assertArrayNotHasKey('hr', $modules);
        $this->actingAs($user)->get(route('assets.index'))->assertOk()
            ->assertSee('data-module="assets"', false)->assertSee('Máy chi nhánh A')->assertDontSee('Máy chi nhánh B');
        $this->get(route('assets.show', $other))->assertForbidden();
    }

    public function test_all_branches_asset_permission_covers_every_branch_without_hr(): void
    {
        $asset = $this->asset(['name' => 'Máy chi nhánh B', 'branch_id' => $this->branchB->id]);
        $receiver = $this->emp(['branch_id' => $this->branchB->id, 'team_id' => null]);
        $user = $this->keeper(['view-assets', 'assign-assets', 'manage-assets-all-branches']);

        $this->actingAs($user)->get(route('assets.index'))->assertOk()->assertSee('Máy chi nhánh B');
        $this->post(route('asset-handovers.store'), ['employee_id' => $receiver->id, 'asset_ids' => [$asset->id], 'issued_on' => '2026-11-18', 'condition_out' => 'Tốt'])
            ->assertSessionHasNoErrors();
        $this->assertSame('in_use', $asset->fresh()->status);
        $this->get(route('employees.index'))->assertForbidden();
    }

    public function test_assets_module_is_separate_from_hr_module(): void
    {
        $modules = $this->modules($this->grantHrAccess($this->hr));

        $hrRoutes = collect($modules['hr']['groups'])->flatMap(fn ($g) => $g['items'])->pluck('key');
        $this->assertNotContains('assets.index', $hrRoutes);
        $this->assertSame(['home', 'hr'], array_slice(array_keys($modules), 0, 2));
        $this->assertSame('main', SidebarMenu::areaForRoute('assets.index'));
    }

    public function test_migration_revokes_default_manager_permission_only_without_access_hr(): void
    {
        $migration = require database_path('migrations/2026_12_30_000001_separate_asset_permissions_from_hr.php');
        $manager = Role::findByName('manager');
        $this->assertFalse($manager->hasPermissionTo('view-assets'));

        $manager->givePermissionTo('view-assets');
        $migration->up();
        $this->assertFalse(Role::findByName('manager')->hasPermissionTo('view-assets'));
        $this->assertTrue(Role::findByName('hr')->hasPermissionTo('manage-assets-all-branches'));

        $this->seed(\Database\Seeders\AccessHrPermissionSeeder::class);
        Role::findByName('manager')->givePermissionTo(['view-assets', 'access-hr']);
        $migration->up();
        $this->assertTrue(Role::findByName('manager')->hasPermissionTo('view-assets'));
    }
}
