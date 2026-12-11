<?php

namespace Tests\Feature;

use App\Models\TeamLeaveApprover;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

class TeamApproversTest extends StaffAccountTestCase
{
    private function leader(array $o = []): User
    {
        return $this->userWithRole('team_leader', $o + ['status' => 'active']);
    }

    public function test_guest_is_redirected_and_user_without_permission_gets_403(): void
    {
        $this->get(route('team-approvers.index'))->assertRedirect(route('login'));
        $this->put(route('team-approvers.update', $this->teamA), [])->assertRedirect(route('login'));

        $this->actingAs($this->manager)->get(route('team-approvers.index'))->assertForbidden();
        $this->actingAs($this->manager)->put(route('team-approvers.update', $this->teamA), ['user_ids' => []])->assertForbidden();
    }

    public function test_hr_sees_teams_and_candidates(): void
    {
        $tl = $this->leader(['name' => 'Trưởng Nhóm An']);
        $this->userWithRole('staff', ['status' => 'active', 'name' => 'Nhân Viên Thường']);

        $response = $this->actingAs($this->hr)->get(route('team-approvers.index'))->assertOk();

        $response->assertSee('Team A')->assertSee('Trưởng Nhóm An')->assertDontSee('Nhân Viên Thường');
        $this->assertTrue($response->viewData('candidates')->pluck('id')->contains($tl->id));
    }

    public function test_sync_adds_replaces_and_clears_approvers_and_logs_the_diff(): void
    {
        $a = $this->leader(['name' => 'Leader A']);
        $b = $this->leader(['name' => 'Leader B']);

        $this->actingAs($this->hr)->put(route('team-approvers.update', $this->teamA), ['user_ids' => [$a->id, $b->id]])->assertRedirect(route('team-approvers.index'))->assertSessionHas('success');
        $this->assertEqualsCanonicalizing([$a->id, $b->id], TeamLeaveApprover::where('team_id', $this->teamA->id)->pluck('user_id')->all());
        $this->assertSame($this->hr->id, (int) TeamLeaveApprover::first()->created_by);

        $this->actingAs($this->hr)->put(route('team-approvers.update', $this->teamA), ['user_ids' => [$b->id]]);
        $this->assertSame([$b->id], TeamLeaveApprover::where('team_id', $this->teamA->id)->pluck('user_id')->all());

        $this->actingAs($this->hr)->put(route('team-approvers.update', $this->teamA), []);
        $this->assertSame(0, TeamLeaveApprover::count());

        $logs = Activity::where('description', 'updated_team_approvers')->orderBy('id')->get();
        $this->assertCount(3, $logs);
        $this->assertEqualsCanonicalizing(['Leader A', 'Leader B'], $logs[0]->properties['added']);
        $this->assertSame(['Leader A'], $logs[1]->properties['removed']);
        $this->assertSame([], $logs[1]->properties['added']);
        $this->assertSame(['Leader B'], $logs[2]->properties['removed']);
    }

    public function test_saving_the_same_list_again_changes_nothing_and_writes_no_log(): void
    {
        $a = $this->leader();
        $this->actingAs($this->hr)->put(route('team-approvers.update', $this->teamA), ['user_ids' => [$a->id]]);
        $this->actingAs($this->hr)->put(route('team-approvers.update', $this->teamA), ['user_ids' => [$a->id]])->assertSessionHas('success');

        $this->assertSame(1, TeamLeaveApprover::count());
        $this->assertSame(1, Activity::where('description', 'updated_team_approvers')->count());
    }

    public function test_duplicate_ids_are_rejected_and_the_pair_is_unique_in_the_database(): void
    {
        $a = $this->leader();

        $this->actingAs($this->hr)->put(route('team-approvers.update', $this->teamA), ['user_ids' => [$a->id, $a->id]])->assertSessionHasErrors('user_ids.1');
        $this->assertSame(0, TeamLeaveApprover::count());

        TeamLeaveApprover::create(['team_id' => $this->teamA->id, 'user_id' => $a->id]);
        $this->expectException(\Illuminate\Database\QueryException::class);
        TeamLeaveApprover::create(['team_id' => $this->teamA->id, 'user_id' => $a->id]);
    }

    public function test_ineligible_users_are_rejected(): void
    {
        $plainStaff = $this->userWithRole('staff', ['status' => 'active']);
        $inactiveLeader = $this->leader(['status' => 'inactive']);
        $ok = $this->leader();

        $this->actingAs($this->hr)->put(route('team-approvers.update', $this->teamA), ['user_ids' => [$plainStaff->id]])->assertSessionHasErrors('user_ids.0');
        $this->actingAs($this->hr)->put(route('team-approvers.update', $this->teamA), ['user_ids' => [$inactiveLeader->id]])->assertSessionHasErrors('user_ids.0');
        $this->actingAs($this->hr)->put(route('team-approvers.update', $this->teamA), ['user_ids' => [999999]])->assertSessionHasErrors('user_ids.0');
        $this->assertSame(0, TeamLeaveApprover::count());

        // Người có quyền duyệt toàn hệ thống (manager) cũng là ứng viên hợp lệ.
        $this->actingAs($this->hr)->put(route('team-approvers.update', $this->teamA), ['user_ids' => [$ok->id, $this->manager->id]])->assertSessionHas('success');
        $this->assertSame(2, TeamLeaveApprover::count());
    }

    public function test_at_most_ten_approvers_per_team(): void
    {
        $ids = collect(range(1, 11))->map(fn () => $this->leader()->id)->all();

        $this->actingAs($this->hr)->put(route('team-approvers.update', $this->teamA), ['user_ids' => $ids])->assertSessionHasErrors('user_ids');
        $this->assertSame(0, TeamLeaveApprover::count());
    }

    public function test_branch_scoped_user_cannot_manage_teams_of_another_branch(): void
    {
        $outsider = $this->outsider();
        $other = $outsider->team;
        $scoped = $this->userWithRole('manager');
        $scoped->givePermissionTo('manage-team-approvers');
        $this->grantHrAccess($scoped);
        $this->emp(['user_id' => $scoped->id]);
        $a = $this->leader();

        $this->actingAs($scoped)->put(route('team-approvers.update', $other), ['user_ids' => [$a->id]])->assertForbidden();
        $this->actingAs($scoped)->put(route('team-approvers.update', $this->teamA), ['user_ids' => [$a->id]])->assertSessionHas('success');

        $teams = $this->actingAs($scoped)->get(route('team-approvers.index'))->assertOk()->viewData('teams');
        $this->assertTrue($teams->pluck('id')->contains($this->teamA->id));
        $this->assertFalse($teams->pluck('id')->contains($other->id));
    }

    public function test_deleting_a_team_or_user_removes_the_configuration(): void
    {
        $a = $this->leader();
        $b = $this->leader();
        TeamLeaveApprover::create(['team_id' => $this->teamA->id, 'user_id' => $a->id]);
        TeamLeaveApprover::create(['team_id' => $this->teamB->id, 'user_id' => $b->id]);

        $a->delete();
        $this->assertSame(1, TeamLeaveApprover::count());
        \Illuminate\Support\Facades\DB::table('teams')->where('id', $this->teamB->id)->delete();
        $this->assertSame(0, TeamLeaveApprover::count());
    }
}
