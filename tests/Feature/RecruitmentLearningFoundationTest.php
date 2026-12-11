<?php

namespace Tests\Feature;

use App\Http\Controllers\Controller;
use App\Models\User;
use Database\Seeders\LearningPermissionsSeeder;
use Database\Seeders\RecruitmentPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RecruitmentLearningFoundationTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = ['admin', 'hr', 'manager', 'director', 'team_leader', 'staff'];

    private function seedRoles(): void
    {
        foreach (self::ROLES as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
    }

    private function rolesHaving(string $permission): array
    {
        return Role::whereHas('permissions', fn ($q) => $q->where('name', $permission))->pluck('name')->sort()->values()->all();
    }

    private function topbarLabels(User $user): array
    {
        return \App\Support\Navigation\SidebarMenu::searchItems($user)->pluck('label')->all();
    }

    public function test_recruitment_seeder_assigns_expected_roles_and_is_idempotent(): void
    {
        $this->seedRoles();
        (new RecruitmentPermissionsSeeder)->run();
        (new RecruitmentPermissionsSeeder)->run();

        foreach (RecruitmentPermissionsSeeder::MAP as $permission => $roles) {
            $expected = $roles;
            sort($expected);
            $this->assertSame($expected, $this->rolesHaving($permission), $permission);
            $this->assertSame(1, Permission::where('name', $permission)->count());
        }
        $this->assertNotContains('manager', $this->rolesHaving('manage-candidates'));
        $this->assertEqualsCanonicalizing(RecruitmentPermissionsSeeder::PERMISSIONS, array_keys(RecruitmentPermissionsSeeder::MAP));
    }

    public function test_learning_seeder_assigns_expected_roles_and_is_idempotent(): void
    {
        $this->seedRoles();
        (new LearningPermissionsSeeder)->run();
        (new LearningPermissionsSeeder)->run();

        foreach (LearningPermissionsSeeder::MAP as $permission => $roles) {
            $expected = $roles;
            sort($expected);
            $this->assertSame($expected, $this->rolesHaving($permission), $permission);
        }
        $this->assertSame(['admin', 'director', 'hr', 'manager', 'staff', 'team_leader'], $this->rolesHaving('view-own-learning'));
        $this->assertEqualsCanonicalizing(LearningPermissionsSeeder::PERMISSIONS, array_keys(LearningPermissionsSeeder::MAP));
    }

    public function test_seeders_do_not_fail_when_roles_are_missing(): void
    {
        (new RecruitmentPermissionsSeeder)->run();
        (new LearningPermissionsSeeder)->run();

        $this->assertTrue(Permission::where('name', 'view-recruitment')->exists());
        $this->assertTrue(Permission::where('name', 'view-own-learning')->exists());
    }

    public function test_migrations_can_roll_back_and_reapply(): void
    {
        $this->seedRoles();
        foreach ([
            ['2026_12_10_000001_add_recruitment_permissions', RecruitmentPermissionsSeeder::PERMISSIONS],
            ['2026_12_10_000002_add_learning_permissions', LearningPermissionsSeeder::PERMISSIONS],
        ] as [$file, $permissions]) {
            $migration = require base_path("database/migrations/{$file}.php");
            $migration->up();
            $this->assertSame(count($permissions), Permission::whereIn('name', $permissions)->count());
            $migration->down();
            $this->assertSame(0, Permission::whereIn('name', $permissions)->count());
            $migration->up();
            $this->assertSame(count($permissions), Permission::whereIn('name', $permissions)->count());
        }
    }

    public function test_permission_groups_have_labels_for_every_permission(): void
    {
        $groups = (new class extends Controller
        {
            public function groups(): array
            {
                return $this->permissionGroups();
            }
        })->groups();

        $this->assertArrayHasKey('Tuyển dụng', $groups);
        $this->assertArrayHasKey('Đào tạo nội bộ', $groups);
        $this->assertEqualsCanonicalizing(RecruitmentPermissionsSeeder::PERMISSIONS, array_keys($groups['Tuyển dụng']));
        $this->assertEqualsCanonicalizing(LearningPermissionsSeeder::PERMISSIONS, array_keys($groups['Đào tạo nội bộ']));
        foreach (array_merge($groups['Tuyển dụng'], $groups['Đào tạo nội bộ']) as $label) {
            $this->assertNotSame('', trim($label));
        }
    }

    public function test_careers_apply_rate_limiter_is_registered_with_three_limits(): void
    {
        $limiter = RateLimiter::limiter('careers-apply');
        $this->assertNotNull($limiter);

        $limits = $limiter(Request::create('/careers/x/apply', 'POST', [], [], [], ['REMOTE_ADDR' => '203.0.113.9']));
        $this->assertCount(3, $limits);
        $this->assertSame([3600, 86400, 600], array_map(fn ($l) => $l->decaySeconds, $limits));
        $this->assertSame([5, 20, 3], array_map(fn ($l) => $l->maxAttempts, $limits));
    }

    public function test_dashboard_renders_when_new_routes_do_not_exist_yet(): void
    {
        $this->seedRoles();
        (new RecruitmentPermissionsSeeder)->run();
        (new LearningPermissionsSeeder)->run();
        $user = User::factory()->create();
        $user->assignRole('admin');

        $this->assertFalse(Route::has('job-requisitions.index'));
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    public function test_topbar_omits_search_items_whose_route_is_missing(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'view-recruitment', 'guard_name' => 'web']));

        $labels = $this->topbarLabels($user);

        $this->assertNotContains('Nhu cầu tuyển dụng', $labels);
        $this->assertNotContains('Ngân hàng ứng viên', $labels);
    }

    public function test_topbar_lists_item_when_route_exists_and_user_has_permission(): void
    {
        Route::middleware(['web', 'auth'])->get('/__test/job-requisitions', fn () => 'ok')->name('job-requisitions.index');
        app('router')->getRoutes()->refreshNameLookups();

        $user = User::factory()->create();
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'view-recruitment', 'guard_name' => 'web']));
        $this->grantHrAccess($user);

        $labels = $this->topbarLabels($user);

        $this->assertContains('Nhu cầu tuyển dụng', $labels);
        $this->assertNotContains('Ngân hàng ứng viên', $labels);
    }
}
