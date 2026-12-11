<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Database\Seeders\OrgChartPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class OrgChartTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    private User $manager;

    private User $staff;

    private Branch $branchA;

    private Branch $branchB;

    private Team $root;

    private Team $child;

    private Team $otherBranchTeam;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->seed(HrFoundationPermissionsSeeder::class);
        $this->seed(OrgChartPermissionsSeeder::class);

        $this->branchA = Branch::create(['name' => 'Branch A', 'code' => 'OCA', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'Branch B', 'code' => 'OCB', 'is_active' => true]);
        $this->root = Team::create(['branch_id' => $this->branchA->id, 'name' => 'Root', 'code' => 'OC-R', 'is_active' => true]);
        $this->child = Team::create(['branch_id' => $this->branchA->id, 'name' => 'Child', 'code' => 'OC-C', 'is_active' => true, 'parent_id' => $this->root->id]);
        $this->otherBranchTeam = Team::create(['branch_id' => $this->branchB->id, 'name' => 'Other', 'code' => 'OC-O', 'is_active' => true]);

        $this->hr = User::factory()->create();
        $this->hr->assignRole('hr');
        $this->manager = User::factory()->create();
        $this->manager->assignRole('manager');
        $this->grantHrAccess($this->manager);
        Employee::create(['user_id' => $this->manager->id, 'branch_id' => $this->branchA->id, 'team_id' => $this->root->id, 'code' => 'OC-M', 'name' => 'Manager A', 'is_active' => true]);
        $this->staff = User::factory()->create();
        $this->staff->assignRole('staff');
        Employee::create(['user_id' => $this->staff->id, 'branch_id' => $this->branchA->id, 'team_id' => $this->child->id, 'code' => 'OC-S', 'name' => 'Staff A', 'is_active' => true]);
        Employee::create(['branch_id' => $this->branchB->id, 'team_id' => $this->otherBranchTeam->id, 'code' => 'OC-B', 'name' => 'Person In B', 'is_active' => true]);
    }

    public function test_page_renders_in_three_views(): void
    {
        foreach (['tree', 'table', 'positions'] as $view) {
            $this->actingAs($this->hr)->get(route('org-chart.index', ['view' => $view]))
                ->assertOk()->assertSee('Sơ đồ tổ chức')->assertSee('Branch A')->assertSee('Child');
        }
    }

    public function test_tree_view_draws_connected_cards_stats_and_vacancy_notes(): void
    {
        $this->root->update(['headcount_quota' => 3]);
        $this->child->update(['headcount_quota' => 1]); // Staff A (1/1) -> đủ; root: Manager A (1/3) -> thiếu 2
        $html = $this->actingAs($this->hr)->get(route('org-chart.index', ['view' => 'tree', 'branch_id' => $this->branchA->id]))
            ->assertOk()->assertSee('orgtree', false)->assertSee('Thiếu 2 so với định biên')
            ->assertSee('2 vị trí còn trống')->assertSee('Thiếu người phụ trách')->getContent();
        // Team con nằm trong <ul> lồng bên trong <li> của team cha
        $this->assertMatchesRegularExpression('/Root.*<ul>.*Child/s', $html);

        $this->child->update(['headcount_quota' => 1]);
        Employee::create(['branch_id' => $this->branchA->id, 'team_id' => $this->child->id, 'code' => 'OC-X', 'name' => 'Extra', 'is_active' => true]);
        $this->actingAs($this->hr)->get(route('org-chart.index', ['view' => 'tree']))->assertOk()->assertSee('Vượt định biên 1');
    }

    public function test_guest_is_redirected_and_user_without_permission_gets_403(): void
    {
        $this->get(route('org-chart.index'))->assertRedirect(route('login'));
        $this->actingAs($this->staff)->get(route('org-chart.index'))->assertForbidden();
    }

    public function test_manager_only_sees_own_branch(): void
    {
        $this->actingAs($this->manager)->get(route('org-chart.index'))
            ->assertOk()->assertSee('Branch A')->assertDontSee('Branch B')->assertDontSee('Person In B');
    }

    public function test_hr_can_update_headcount_and_activity_is_logged(): void
    {
        $this->actingAs($this->hr)->put(route('org-chart.headcount', $this->root), ['headcount_quota' => 7])->assertRedirect();

        $this->assertSame(7, $this->root->fresh()->headcount_quota);
        $log = Activity::where('description', 'updated_team_headcount')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertEquals(0, $log->properties['old']);
        $this->assertEquals(7, $log->properties['new']);
    }

    public function test_headcount_validation_rejects_negative_values(): void
    {
        $this->actingAs($this->hr)->put(route('org-chart.headcount', $this->root), ['headcount_quota' => -1])
            ->assertSessionHasErrors('headcount_quota');
    }

    public function test_user_without_edit_headcount_gets_403(): void
    {
        $this->actingAs($this->manager)->put(route('org-chart.headcount', $this->root), ['headcount_quota' => 5])->assertForbidden();
        $this->assertSame(0, $this->root->fresh()->headcount_quota);
    }

    public function test_user_with_permission_but_other_branch_gets_403(): void
    {
        $this->manager->givePermissionTo('edit-headcount');
        $this->actingAs($this->manager)->put(route('org-chart.headcount', $this->otherBranchTeam), ['headcount_quota' => 5])->assertForbidden();
        $this->assertSame(0, $this->otherBranchTeam->fresh()->headcount_quota);
    }

    public function test_edit_teams_permission_cannot_change_quota_via_teams_update(): void
    {
        $this->actingAs($this->teamEditor())->put(route('teams.update', $this->root), [
            'code' => 'OC-R', 'name' => 'Root renamed', 'branch_id' => $this->branchA->id, 'headcount_quota' => 99,
        ])->assertSessionDoesntHaveErrors();

        $root = $this->root->fresh();
        $this->assertSame('Root renamed', $root->name);
        $this->assertSame(0, $root->headcount_quota);
    }

    private function editTeam(User $editor, Team $team, array $data)
    {
        return $this->actingAs($editor)->put(route('teams.update', $team), array_merge([
            'code' => $team->code, 'name' => $team->name, 'branch_id' => $team->branch_id,
        ], $data));
    }

    public function test_team_cannot_be_its_own_parent(): void
    {
        $this->editTeam($this->teamEditor(), $this->root, ['parent_id' => $this->root->id])->assertSessionHasErrors('parent_id');
    }

    public function test_team_cannot_move_under_its_descendant(): void
    {
        $this->editTeam($this->teamEditor(), $this->root, ['parent_id' => $this->child->id])->assertSessionHasErrors('parent_id');
        $this->assertNull($this->root->fresh()->parent_id);
    }

    public function test_parent_must_be_in_same_branch(): void
    {
        $this->editTeam($this->teamEditor(), $this->child, ['parent_id' => $this->otherBranchTeam->id])->assertSessionHasErrors('parent_id');
    }

    public function test_valid_parent_is_saved_and_depth_limit_enforced(): void
    {
        $editor = $this->teamEditor();
        $leaf = Team::create(['branch_id' => $this->branchA->id, 'name' => 'Leaf', 'code' => 'OC-L', 'is_active' => true]);
        $this->editTeam($editor, $leaf, ['parent_id' => $this->child->id, 'sort_order' => 3])->assertSessionDoesntHaveErrors();
        $this->assertSame($this->child->id, $leaf->fresh()->parent_id);
        $this->assertSame(3, $leaf->fresh()->sort_order);

        // root -> child -> leaf là 3 cấp; thêm tới cấp 5 được, cấp 6 bị chặn
        $parent = $leaf;
        foreach ([4, 5] as $level) {
            $t = Team::create(['branch_id' => $this->branchA->id, 'name' => 'L'.$level, 'code' => 'OC-L'.$level, 'is_active' => true]);
            $this->editTeam($editor, $t, ['parent_id' => $parent->id])->assertSessionDoesntHaveErrors();
            $parent = $t;
        }
        $tooDeep = Team::create(['branch_id' => $this->branchA->id, 'name' => 'L6', 'code' => 'OC-L6', 'is_active' => true]);
        $this->editTeam($editor, $tooDeep, ['parent_id' => $parent->id])->assertSessionHasErrors('parent_id');
    }

    public function test_team_store_accepts_parent(): void
    {
        $editor = User::factory()->create();
        $editor->givePermissionTo(Permission::firstOrCreate(['name' => 'create-teams', 'guard_name' => 'web']));
        $this->grantHrAccess($editor);
        $this->actingAs($editor)->post(route('teams.store'), [
            'code' => 'OC-N', 'name' => 'New', 'branch_id' => $this->branchA->id, 'parent_id' => $this->root->id,
        ])->assertSessionDoesntHaveErrors();
        $this->assertSame($this->root->id, Team::where('code', 'OC-N')->value('parent_id'));
    }

    public function test_resigned_on_is_set_on_resign_and_cleared_on_reactivation(): void
    {
        $employee = Employee::where('code', 'OC-S')->first();
        $this->hr->givePermissionTo(Permission::firstOrCreate(['name' => 'delete-employees', 'guard_name' => 'web']));

        $this->actingAs($this->hr)->post(route('hr-profiles.resign', $employee), ['reason' => 'Nghỉ'])->assertRedirect();
        $this->assertSame(today()->toDateString(), $employee->fresh()->resigned_on->toDateString());

        $employee->fresh()->update(['is_active' => true]);
        $this->assertNull($employee->fresh()->resigned_on);

        $this->actingAs($this->hr)->delete(route('employees.destroy', $employee))->assertRedirect();
        $this->assertFalse($employee->fresh()->is_active);
        $this->assertSame(today()->toDateString(), $employee->fresh()->resigned_on->toDateString());
    }

    private function teamEditor(): User
    {
        $editor = User::factory()->create();
        $editor->givePermissionTo(Permission::firstOrCreate(['name' => 'edit-teams', 'guard_name' => 'web']));

        return $this->grantHrAccess($editor);
    }
}
