<?php

namespace Tests\Feature\TableSort;

use App\Models\CustomerReview;
use App\Models\Employee;
use App\Models\EmployeeReport;
use App\Models\Penalty;
use App\Models\Regulation;
use App\Models\Reward;
use App\Models\RewardCategory;
use App\Models\RewardType;
use App\Models\Theme;
use App\Models\User;
use App\Models\Violation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class KyLuatSortTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $perms): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create();
        foreach ($perms as $p) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $p]));
        }

        return $user;
    }

    private function assertSortable(User $user, string $route, array $keys): void
    {
        foreach ($keys as $key) {
            foreach (['asc', 'desc'] as $dir) {
                $this->actingAs($user)->get(route($route, ['sort' => $key, 'dir' => $dir]))->assertOk();
            }
        }
        $this->actingAs($user)->get(route($route, ['sort' => 'zzz', 'dir' => 'desc']))->assertOk();
        $this->actingAs($user)->get(route($route))->assertOk();
    }

    public function test_penalties_sort(): void
    {
        $e1 = Employee::create(['code' => 'E1', 'name' => 'Zed', 'is_active' => true]);
        $e2 = Employee::create(['code' => 'E2', 'name' => 'Amy', 'is_active' => true]);
        $v = Violation::create(['name' => 'Đi trễ', 'points_deducted' => 5, 'money_deducted' => 0, 'is_active' => true]);
        foreach ([[$e1, 'P-1', 5], [$e2, 'P-2', 9]] as [$e, $code, $pts]) {
            Penalty::create(['code' => $code, 'employee_id' => $e->id, 'violation_id' => $v->id, 'status' => 'pending', 'total_points_deducted' => $pts, 'total_money_deducted' => 0]);
        }
        $user = $this->user(['view-penalties', 'approve-penalties']);

        $this->assertSortable($user, 'penalties.index', ['code', 'employee', 'violation', 'points', 'created_at', 'status']);
        $codes = fn (string $q) => $this->actingAs($user)->get(route('penalties.index').$q)->viewData('penalties')->pluck('code')->all();
        $this->assertSame(['P-2', 'P-1'], $codes('?sort=employee&dir=asc'));
        $this->assertSame(['P-2', 'P-1'], $codes('?sort=points&dir=desc'));
    }

    public function test_rewards_sort(): void
    {
        $e = Employee::create(['code' => 'E1', 'name' => 'Amy', 'is_active' => true]);
        $cat = RewardCategory::create(['name' => 'C', 'is_active' => true]);
        $t = RewardType::create(['reward_category_id' => $cat->id, 'name' => 'T', 'default_points' => 3, 'is_active' => true]);
        Reward::create(['code' => 'R-A', 'employee_id' => $e->id, 'reward_type_id' => $t->id, 'status' => 'pending', 'total_points_awarded' => 2]);
        Reward::create(['code' => 'R-B', 'employee_id' => $e->id, 'reward_type_id' => $t->id, 'status' => 'pending', 'total_points_awarded' => 8]);
        $user = $this->user(['view-rewards']);

        $this->assertSortable($user, 'rewards.index', ['code', 'employee', 'reward_type', 'points', 'created_at', 'status']);
        $codes = $this->actingAs($user)->get(route('rewards.index', ['sort' => 'points', 'dir' => 'desc']))->viewData('rewards')->pluck('code')->all();
        $this->assertSame(['R-B', 'R-A'], $codes);
    }

    public function test_reward_categories_and_types_sort(): void
    {
        $cat = RewardCategory::create(['name' => 'Zeta', 'is_active' => true]);
        RewardCategory::create(['name' => 'Alpha', 'is_active' => true]);
        RewardType::create(['reward_category_id' => $cat->id, 'name' => 'T', 'default_points' => 3, 'is_active' => true]);

        $this->assertSortable($this->user(['view-reward-categories']), 'reward-categories.index', ['name', 'description', 'reward_types_count', 'status']);
        $this->assertSortable($this->user(['view-reward-types']), 'reward-types.index', ['name', 'category', 'description', 'default_points', 'rewards_count', 'status']);
    }

    public function test_regulations_and_violations_sort(): void
    {
        $r = Regulation::create(['name' => 'Zulu', 'is_active' => true]);
        Regulation::create(['name' => 'Alpha', 'is_active' => true]);
        Violation::create(['name' => 'V1', 'regulation_id' => $r->id, 'points_deducted' => 9, 'money_deducted' => 0, 'severity' => 'high', 'is_active' => true]);
        Violation::create(['name' => 'V2', 'points_deducted' => 1, 'money_deducted' => 0, 'severity' => 'low', 'is_active' => true]);

        $reg = $this->user(['view-regulations']);
        $this->assertSortable($reg, 'regulations.index', ['name', 'description', 'violations_count', 'effective_date', 'status']);
        $names = $this->actingAs($reg)->get(route('regulations.index', ['sort' => 'name', 'dir' => 'desc']))->viewData('regulations')->pluck('name')->all();
        $this->assertSame(['Zulu', 'Alpha'], array_values(array_intersect($names, ['Zulu', 'Alpha'])));

        $vio = $this->user(['view-violations']);
        $this->assertSortable($vio, 'violations.index', ['name', 'regulation', 'severity', 'penalty_type', 'points', 'money', 'status']);
        $names = fn (string $q) => $this->actingAs($vio)->get(route('violations.index').$q)->viewData('violations')->pluck('name')->filter(fn ($n) => in_array($n, ['V1', 'V2'], true))->values()->all();
        $this->assertSame(['V2', 'V1'], $names(''), 'mặc định điểm tăng dần');
        $this->assertSame(['V1', 'V2'], $names('?sort=points&dir=desc'));
        $this->assertSame(['V1', 'V2'], $names('?sort=points_desc'), 'link cũ points_desc');
        $this->assertSame(['V2', 'V1'], $names('?sort=points_asc'), 'link cũ points_asc');
        $this->assertSame(['V1', 'V2'], $names('?sort=severity&dir=desc'));
    }

    public function test_violations_page_renders_with_empty_and_active_filters(): void
    {
        $user = $this->user(['view-violations']);

        $this->actingAs($user)->get(route('violations.index', [
            'search' => '', 'regulation_id' => '', 'penalty_type' => '', 'severity' => '', 'status' => '',
        ]))->assertOk()->assertSee('Vi phạm trong danh mục');

        $this->actingAs($user)->get(route('violations.index', ['status' => '0']))
            ->assertOk()->assertSee('Đang áp dụng')->assertSee('Xóa bộ lọc');
    }

    public function test_violations_can_be_filtered_by_severity(): void
    {
        Violation::create(['name' => 'Ca sáng A', 'severity' => 'low', 'is_active' => true]);
        Violation::create(['name' => 'Ca sáng B', 'severity' => 'high', 'is_active' => true]);
        $user = $this->user(['view-violations']);

        $response = $this->actingAs($user)->get(route('violations.index', ['severity' => 'low']));
        $response->assertOk()->assertSee('Mức độ vi phạm');
        $this->assertSame(['Ca sáng A'], $response->viewData('violations')->pluck('name')->all());
    }

    public function test_reports_sort(): void
    {
        $a = Employee::create(['code' => 'E1', 'name' => 'Amy', 'is_active' => true]);
        $b = Employee::create(['code' => 'E2', 'name' => 'Bob', 'is_active' => true]);
        EmployeeReport::create(['code' => 'RP-1', 'reporter_employee_id' => $a->id, 'reported_employee_id' => $b->id, 'description' => 'x', 'status' => 'pending', 'reward_points' => 1, 'created_by' => $a->id]);
        EmployeeReport::create(['code' => 'RP-2', 'reporter_employee_id' => $b->id, 'reported_employee_id' => $a->id, 'description' => 'y', 'status' => 'pending', 'reward_points' => 4, 'created_by' => $a->id]);
        $user = $this->user(['view-reports', 'approve-reports']);

        $this->assertSortable($user, 'reports.index', ['code', 'reported', 'reporter', 'violation', 'points', 'created_at', 'status']);
        $codes = $this->actingAs($user)->get(route('reports.index', ['sort' => 'points', 'dir' => 'desc']))->viewData('reports')->pluck('code')->all();
        $this->assertSame(['RP-2', 'RP-1'], $codes);
    }

    public function test_customer_reviews_sort(): void
    {
        CustomerReview::factory()->create(['rating' => 1, 'points_total' => -5]);
        CustomerReview::factory()->create(['rating' => 3, 'points_total' => -1]);
        $user = $this->user(['view-customer-reviews', 'view-all-branch-customer-reviews']);

        $this->assertSortable($user, 'customer-reviews.index', ['reference_code', 'occurred_at', 'branch', 'rating', 'reason', 'points', 'status']);
        $pts = $this->actingAs($user)->get(route('customer-reviews.index', ['sort' => 'points', 'dir' => 'asc']))->viewData('reviews')->pluck('points_total')->all();
        $this->assertSame([-5, -1], $pts);
    }

    public function test_activity_log_sort(): void
    {
        $user = $this->user(['view-activity-log']);
        activity()->causedBy($user)->inLog('branch')->log('Alpha action');
        activity()->causedBy($user)->inLog('team')->log('Zulu action');

        $this->assertSortable($user, 'activity.log', ['created_at', 'causer', 'log_name', 'description']);
        $d = $this->actingAs($user)->get(route('activity.log', ['sort' => 'description', 'dir' => 'desc']))->viewData('activities')->pluck('description')->all();
        $this->assertSame(['Zulu action', 'Alpha action'], $d);
    }

    public function test_themes_sort(): void
    {
        Theme::create(['name' => 'B', 'slug' => 'b', 'level' => 2, 'priority' => 5, 'status' => 'active', 'scope' => ['login'], 'config' => []]);
        Theme::create(['name' => 'A', 'slug' => 'a', 'level' => 1, 'priority' => 1, 'status' => 'draft', 'scope' => ['login'], 'config' => []]);
        $user = $this->user(['manage-settings']);

        $this->assertSortable($user, 'themes.index', ['name', 'level', 'schedule', 'status']);
        $n = fn (string $q) => $this->actingAs($user)->get(route('themes.index').$q)->viewData('themes')->pluck('name')->all();
        $this->assertSame(['B', 'A'], $n(''), 'mặc định theo priority giảm dần');
        $this->assertSame(['A', 'B'], $n('?sort=name&dir=asc'));
    }
}
