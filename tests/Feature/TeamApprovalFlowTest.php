<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Notification;
use App\Models\TeamLeaveApprover;
use App\Models\User;
use App\Services\NotificationService;
use Spatie\Activitylog\Models\Activity;

class TeamApprovalFlowTest extends StaffAccountTestCase
{
    private User $leader;

    private Employee $leaderEmployee;

    private User $memberUser;

    private Employee $member;

    private Employee $otherTeamMember;

    protected function setUp(): void
    {
        parent::setUp();
        $this->leader = $this->userWithRole('team_leader', ['status' => 'active']);
        $this->leaderEmployee = $this->emp(['user_id' => $this->leader->id]);
        $this->memberUser = $this->userWithRole('staff', ['status' => 'active']);
        $this->member = $this->emp(['user_id' => $this->memberUser->id]);
        $this->otherTeamMember = $this->emp(['team_id' => $this->teamB->id]);
        TeamLeaveApprover::create(['team_id' => $this->teamA->id, 'user_id' => $this->leader->id]);
    }

    public function test_team_approver_can_approve_and_reject_leave_of_team_members(): void
    {
        $approve = $this->leaveFor($this->member);
        $reject = $this->leaveFor($this->member);

        $this->actingAs($this->leader)->post(route('leave-requests.approve', $approve))->assertRedirect()->assertSessionHas('success');
        $this->actingAs($this->leader)->post(route('leave-requests.reject', $reject), ['rejection_reason' => 'Thiếu người'])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('approved', $approve->fresh()->status);
        $this->assertSame($this->leader->id, (int) $approve->fresh()->reviewed_by);
        $this->assertSame('rejected', $reject->fresh()->status);
        $this->assertSame('Thiếu người', $reject->fresh()->rejection_reason);
    }

    public function test_team_approver_can_approve_and_reject_staff_requests_of_team_members(): void
    {
        $approve = $this->staffRequestFor($this->member);
        $reject = $this->staffRequestFor($this->member);

        $this->actingAs($this->leader)->post(route('staff-requests.approve', $approve))->assertRedirect()->assertSessionHas('success');
        $this->actingAs($this->leader)->post(route('staff-requests.reject', $reject), ['rejection_reason' => 'Không hợp lý'])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('approved', $approve->fresh()->status);
        $this->assertSame('rejected', $reject->fresh()->status);
    }

    public function test_requests_of_another_team_are_forbidden(): void
    {
        $leave = $this->leaveFor($this->otherTeamMember);
        $staff = $this->staffRequestFor($this->otherTeamMember);

        $this->actingAs($this->leader)->post(route('leave-requests.approve', $leave))->assertForbidden();
        $this->actingAs($this->leader)->post(route('leave-requests.reject', $leave), ['rejection_reason' => 'x'])->assertForbidden();
        $this->actingAs($this->leader)->post(route('staff-requests.approve', $staff))->assertForbidden();
        $this->actingAs($this->leader)->post(route('staff-requests.reject', $staff), ['rejection_reason' => 'x'])->assertForbidden();

        $this->assertSame('pending', $leave->fresh()->status);
        $this->assertSame('pending', $staff->fresh()->status);
    }

    public function test_team_approver_cannot_approve_their_own_requests(): void
    {
        $leave = $this->leaveFor($this->leaderEmployee);
        $staff = $this->staffRequestFor($this->leaderEmployee);

        $this->actingAs($this->leader)->post(route('leave-requests.approve', $leave))->assertForbidden();
        $this->actingAs($this->leader)->post(route('staff-requests.approve', $staff))->assertForbidden();
        $this->actingAs($this->leader)->post(route('staff-requests.reject', $staff), ['rejection_reason' => 'x'])->assertForbidden();

        $this->assertSame('pending', $leave->fresh()->status);
        $this->assertSame('pending', $staff->fresh()->status);
    }

    public function test_regression_team_leader_without_configuration_still_gets_403(): void
    {
        $unconfigured = $this->userWithRole('team_leader', ['status' => 'active']);
        $this->emp(['user_id' => $unconfigured->id]);
        $leave = $this->leaveFor($this->member);
        $staff = $this->staffRequestFor($this->member);

        $this->actingAs($unconfigured)->post(route('leave-requests.approve', $leave))->assertForbidden();
        $this->actingAs($unconfigured)->post(route('staff-requests.approve', $staff))->assertForbidden();
        // Có cấu hình nhưng đã bị gỡ khỏi đội → cũng 403.
        TeamLeaveApprover::query()->delete();
        $this->actingAs($this->leader)->post(route('leave-requests.approve', $leave))->assertForbidden();

        $this->assertSame('pending', $leave->fresh()->status);
        $this->assertSame('pending', $staff->fresh()->status);
    }

    public function test_team_approver_without_the_permission_is_forbidden(): void
    {
        $this->leader->revokePermissionTo('approve-team-requests');
        $this->leader->removeRole('team_leader');
        $this->leader->assignRole('staff');
        $leave = $this->leaveFor($this->member);

        $this->actingAs($this->leader)->post(route('leave-requests.approve', $leave))->assertForbidden();
    }

    public function test_regression_manager_still_approves_every_request_including_their_own(): void
    {
        $ownEmployee = $this->manager->employee;
        $leaves = [$this->leaveFor($this->member), $this->leaveFor($this->otherTeamMember), $this->leaveFor($ownEmployee)];
        $staff = [$this->staffRequestFor($this->member), $this->staffRequestFor($this->otherTeamMember), $this->staffRequestFor($ownEmployee)];

        foreach ($leaves as $leave) {
            $this->actingAs($this->manager)->post(route('leave-requests.approve', $leave))->assertRedirect()->assertSessionHas('success');
            $this->assertSame('approved', $leave->fresh()->status);
        }
        foreach ($staff as $request) {
            $this->actingAs($this->manager)->post(route('staff-requests.approve', $request))->assertRedirect()->assertSessionHas('success');
            $this->assertSame('approved', $request->fresh()->status);
        }
    }

    /**
     * Đổi kỳ vọng nghiệp vụ (đã duyệt): role hr nay được HrRoleOperationalPermissionsSeeder cấp approve-leave-requests
     * (làm thay việc duyệt đơn của manager), nên không còn bị 403 khi duyệt; nhân viên thường vẫn bị chặn.
     */
    public function test_hr_can_approve_via_operational_permission_but_staff_remains_forbidden(): void
    {
        $leave = $this->leaveFor($this->member);

        $this->assertFalse($this->hr->can('approve-team-requests'));
        $this->assertTrue($this->hr->can('approve-leave-requests'));
        $this->actingAs($this->memberUser)->post(route('leave-requests.approve', $leave))->assertForbidden();
        $this->actingAs($this->hr)->post(route('leave-requests.approve', $leave))->assertRedirect();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->post(route('leave-requests.approve', $this->leaveFor($this->member)))->assertRedirect(route('login'));
        $this->post(route('staff-requests.approve', $this->staffRequestFor($this->member)))->assertRedirect(route('login'));
    }

    public function test_repeated_approval_is_applied_only_once(): void
    {
        $leave = $this->leaveFor($this->member);
        $staff = $this->staffRequestFor($this->member);

        $this->actingAs($this->leader)->post(route('leave-requests.approve', $leave))->assertRedirect();
        $this->actingAs($this->leader)->post(route('leave-requests.approve', $leave))->assertForbidden();
        $this->actingAs($this->leader)->post(route('staff-requests.approve', $staff))->assertRedirect();
        $this->actingAs($this->leader)->post(route('staff-requests.approve', $staff))->assertForbidden();

        $this->assertSame(1, Activity::where('description', 'like', 'Duyệt đơn xin nghỉ%')->count());
        $this->assertSame(1, Activity::where('description', 'like', 'Duyệt yêu cầu%')->count());
        $this->assertSame(1, Notification::where('type', 'leave_approved')->where('user_id', $this->memberUser->id)->count());
    }

    public function test_lists_show_own_and_team_requests_only(): void
    {
        $mine = $this->leaveFor($this->leaderEmployee);
        $team = $this->leaveFor($this->member);
        $other = $this->leaveFor($this->otherTeamMember);
        $mineStaff = $this->staffRequestFor($this->leaderEmployee);
        $teamStaff = $this->staffRequestFor($this->member);
        $otherStaff = $this->staffRequestFor($this->otherTeamMember);

        $leaveIds = $this->actingAs($this->leader)->get(route('leave-requests.index'))->assertOk()->viewData('leaveRequests')->pluck('id');
        $this->assertEqualsCanonicalizing([$mine->id, $team->id], $leaveIds->all());
        $this->assertFalse($leaveIds->contains($other->id));

        $hub = $this->actingAs($this->leader)->get(route('staff-requests.index'))->assertOk();
        $rows = collect($hub->viewData('requests')->items());
        $this->assertEqualsCanonicalizing(
            [$mine->code, $team->code, $mineStaff->code, $teamStaff->code],
            $rows->pluck('code')->all()
        );
        $this->assertNotContains($other->code, $rows->pluck('code')->all());
        $this->assertNotContains($otherStaff->code, $rows->pluck('code')->all());
        $this->assertTrue($hub->viewData('isTeamApprover'));
        $this->assertFalse($hub->viewData('isApprover'));

        // Chỉ đơn của người khác trong đội mới có nút duyệt; đơn của chính mình thì không.
        $byCode = $rows->keyBy('code');
        $this->assertTrue($byCode[$team->code]['can_approve']);
        $this->assertTrue($byCode[$teamStaff->code]['can_approve']);
        $this->assertFalse($byCode[$mine->code]['can_approve']);
        $this->assertFalse($byCode[$mineStaff->code]['can_approve']);
    }

    public function test_plain_staff_and_unconfigured_leader_still_only_see_their_own(): void
    {
        $this->leaveFor($this->member);
        $mine = $this->leaveFor($this->leaderEmployee);
        TeamLeaveApprover::query()->delete();

        $ids = $this->actingAs($this->leader)->get(route('leave-requests.index'))->assertOk()->viewData('leaveRequests')->pluck('id');
        $this->assertSame([$mine->id], $ids->all());
        $this->assertFalse($this->actingAs($this->leader)->get(route('staff-requests.index'))->viewData('isTeamApprover'));
    }

    public function test_hub_filters_cannot_widen_the_scope_of_a_team_approver(): void
    {
        $this->leaveFor($this->otherTeamMember);
        $team = $this->leaveFor($this->member);

        $rows = collect($this->actingAs($this->leader)->get(route('staff-requests.index', ['employee_id' => $this->otherTeamMember->id]))->viewData('requests')->items());
        $this->assertCount(0, $rows);
        $rows = collect($this->actingAs($this->leader)->get(route('staff-requests.index', ['employee_id' => $this->member->id]))->viewData('requests')->items());
        $this->assertSame([$team->code], $rows->pluck('code')->all());
    }

    public function test_details_endpoint_follows_the_same_scope(): void
    {
        $team = $this->leaveFor($this->member);
        $other = $this->leaveFor($this->otherTeamMember);
        $teamStaff = $this->staffRequestFor($this->member);
        $otherStaff = $this->staffRequestFor($this->otherTeamMember);

        $this->actingAs($this->leader)->getJson(route('staff-requests.details', ['type' => 'leave', 'id' => $team->id]))->assertOk()->assertJsonPath('can_approve', true);
        $this->actingAs($this->leader)->getJson(route('staff-requests.details', ['type' => 'business_trip', 'id' => $teamStaff->id]))->assertOk()->assertJsonPath('can_approve', true);
        $this->actingAs($this->leader)->getJson(route('staff-requests.details', ['type' => 'leave', 'id' => $other->id]))->assertForbidden();
        $this->actingAs($this->leader)->getJson(route('staff-requests.details', ['type' => 'business_trip', 'id' => $otherStaff->id]))->assertForbidden();
    }

    public function test_notifications_include_team_approvers_only_when_configured(): void
    {
        $service = app(NotificationService::class);
        $leave = $this->leaveFor($this->member);

        $service->notifyLeaveRequestCreated($leave);
        $this->assertSame(1, Notification::where('user_id', $this->leader->id)->where('type', 'leave_created')->count());
        $this->assertSame(1, Notification::where('user_id', $this->manager->id)->where('type', 'leave_created')->count());
        $this->assertSame(1, Notification::where('user_id', $this->memberUser->id)->where('type', 'leave_created')->count());

        $staff = $this->staffRequestFor($this->member);
        $service->notifyStaffRequestCreated($staff);
        $this->assertSame(1, Notification::where('user_id', $this->leader->id)->where('type', 'staff_request_created')->count());

        // Không cấu hình → người có quyền team nhưng không được giao đội này không nhận thông báo.
        $other = $this->leaveFor($this->otherTeamMember);
        $service->notifyLeaveRequestCreated($other);
        $this->assertSame(1, Notification::where('user_id', $this->leader->id)->where('type', 'leave_created')->count());
        $this->assertSame(2, Notification::where('user_id', $this->manager->id)->where('type', 'leave_created')->count());
    }

    public function test_approver_is_not_notified_about_their_own_request_as_a_pending_task(): void
    {
        $leave = $this->leaveFor($this->leaderEmployee);

        app(NotificationService::class)->notifyLeaveRequestCreated($leave);

        $titles = Notification::where('user_id', $this->leader->id)->pluck('title')->all();
        $this->assertSame(['Đơn xin nghỉ đã gửi duyệt'], $titles);
    }
}
