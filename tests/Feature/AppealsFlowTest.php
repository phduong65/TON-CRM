<?php

namespace Tests\Feature;

use App\Models\Appeal;
use App\Models\Employee;
use App\Models\EmployeeScore;
use App\Models\MonthlyEmployeeScore;
use App\Models\Notification;
use App\Models\Penalty;
use App\Models\PenaltyMember;
use App\Models\Setting;
use App\Models\User;
use App\Models\Violation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Luồng khiếu nại phiếu phạt: tạo (chọn phiếu của mình) -> duyệt/từ chối -> hoàn điểm. */
class AppealsFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $reviewer;
    private User $staffUser;
    private User $otherUser;
    private User $memberUser;
    private Employee $staffEmp;
    private Employee $otherEmp;
    private Employee $memberEmp;
    private Violation $violation;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['default_score_per_month' => 100, 'greenzone_min' => 90, 'yellowzone_min' => 80, 'orangezone_min' => 70] as $k => $v) {
            Setting::create(['key' => $k, 'value' => $v]);
        }
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $review = Permission::firstOrCreate(['name' => 'review-appeals']);
        $view   = Permission::firstOrCreate(['name' => 'view-appeals']);
        $create = Permission::firstOrCreate(['name' => 'create-appeals']);

        Role::firstOrCreate(['name' => 'manager'])->givePermissionTo([$review, $view, $create]);
        Role::firstOrCreate(['name' => 'staff'])->givePermissionTo([$view, $create]);

        $this->reviewer   = User::factory()->create();
        $this->reviewer->assignRole('manager');
        $this->staffUser  = User::factory()->create();
        $this->staffUser->assignRole('staff');
        $this->otherUser  = User::factory()->create();
        $this->otherUser->assignRole('staff');
        $this->memberUser = User::factory()->create();
        $this->memberUser->assignRole('staff');

        $this->staffEmp  = Employee::create(['user_id' => $this->staffUser->id, 'code' => 'EMP-S01', 'name' => 'Nhân viên S', 'is_active' => true]);
        $this->otherEmp  = Employee::create(['user_id' => $this->otherUser->id, 'code' => 'EMP-O01', 'name' => 'Nhân viên O', 'is_active' => true]);
        $this->memberEmp = Employee::create(['user_id' => $this->memberUser->id, 'code' => 'EMP-M01', 'name' => 'Nhân viên M', 'is_active' => true]);

        $this->violation = Violation::create(['name' => 'Đi trễ', 'points_deducted' => 10, 'money_deducted' => 0, 'is_active' => true]);
    }

    private function penalty(Employee $emp, string $status = 'approved', string $code = 'PNL-T-001', int $points = 10): Penalty
    {
        return Penalty::create([
            'code' => $code, 'employee_id' => $emp->id, 'violation_id' => $this->violation->id,
            'status' => $status, 'total_points_deducted' => $points, 'total_money_deducted' => 0,
            'created_by' => $this->reviewer->id, 'approved_by' => $this->reviewer->id, 'approved_at' => now(),
        ]);
    }

    private function pendingAppeal(Penalty $penalty, User $by): Appeal
    {
        return Appeal::create(['penalty_id' => $penalty->id, 'appellant_id' => $by->id, 'reason' => 'Không đúng', 'status' => 'pending']);
    }

    /** Mô phỏng điểm đã bị trừ khi phiếu được duyệt (EmployeeScore âm + monthly score). */
    private function deduct(Employee $emp, int $points): MonthlyEmployeeScore
    {
        $monthly = MonthlyEmployeeScore::ensureExists($emp->id, now()->month, now()->year);
        $monthly->deduct($points);

        return $monthly->refresh();
    }

    private function monthly(Employee $emp): MonthlyEmployeeScore
    {
        return MonthlyEmployeeScore::where('employee_id', $emp->id)->where('month', now()->month)->where('year', now()->year)->firstOrFail();
    }

    // ── A. Tạo khiếu nại ─────────────────────────────────────────────────────

    public function test_staff_can_create_appeal_for_own_approved_penalty(): void
    {
        $p = $this->penalty($this->staffEmp);

        $this->actingAs($this->staffUser)
            ->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'Tôi có mặt đúng giờ'])
            ->assertRedirect(route('appeals.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('appeals', ['penalty_id' => $p->id, 'appellant_id' => $this->staffUser->id, 'status' => 'pending']);
        // Người duyệt nhận thông báo, người khiếu nại thì không tự nhận
        $this->assertSame(1, Notification::where('user_id', $this->reviewer->id)->where('type', 'appeal_created')->count());
        $this->assertSame(0, Notification::where('user_id', $this->staffUser->id)->count());
    }

    public function test_cannot_appeal_another_employees_penalty(): void
    {
        $p = $this->penalty($this->otherEmp);

        $this->actingAs($this->staffUser)
            ->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'x'])
            ->assertSessionHasErrors('penalty_id');

        $this->assertDatabaseCount('appeals', 0);
    }

    public function test_legacy_penalty_appeal_route_still_owner_only(): void
    {
        $p = $this->penalty($this->otherEmp);

        $this->actingAs($this->staffUser)
            ->post(route('penalties.appeal', $p), ['reason' => 'x'])
            ->assertStatus(403);

        $own = $this->penalty($this->staffEmp, 'approved', 'PNL-T-002');
        $this->actingAs($this->staffUser)
            ->post(route('penalties.appeal', $own), ['reason' => 'ok'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appeals', ['penalty_id' => $own->id, 'status' => 'pending']);
    }

    public function test_pending_or_revoked_penalty_cannot_be_appealed(): void
    {
        $pending = $this->penalty($this->staffEmp, 'pending', 'PNL-T-010');
        $revoked = $this->penalty($this->staffEmp, 'revoked', 'PNL-T-011');

        foreach ([$pending, $revoked] as $p) {
            $this->actingAs($this->staffUser)
                ->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'x'])
                ->assertSessionHasErrors('penalty_id');
        }

        $this->assertDatabaseCount('appeals', 0);
    }

    public function test_duplicate_pending_appeal_is_blocked(): void
    {
        $p = $this->penalty($this->staffEmp);
        $this->pendingAppeal($p, $this->staffUser);

        $this->actingAs($this->staffUser)
            ->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'lần 2'])
            ->assertSessionHasErrors('penalty_id');

        $this->assertSame(1, Appeal::where('penalty_id', $p->id)->count());
    }

    public function test_reason_is_required_and_max_1000(): void
    {
        $p = $this->penalty($this->staffEmp);

        $this->actingAs($this->staffUser)->post(route('appeals.store'), ['penalty_id' => $p->id])->assertSessionHasErrors('reason');
        $this->actingAs($this->staffUser)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => str_repeat('a', 1001)])->assertSessionHasErrors('reason');
    }

    public function test_index_prefills_own_penalty_from_query(): void
    {
        $p = $this->penalty($this->staffEmp, 'approved', 'PNL-T-020');

        $res = $this->actingAs($this->staffUser)->get(route('appeals.index', ['penalty' => $p->id]))->assertOk();

        $res->assertSee('// auto-open create-appeal modal', false);
        $res->assertSee('value="' . $p->id . '" selected', false);
        $res->assertDontSee("pcrmAlert('error'", false);
    }

    public function test_index_does_not_prefill_or_leak_other_employees_penalty(): void
    {
        $p = $this->penalty($this->otherEmp, 'approved', 'PNL-T-030');

        $res = $this->actingAs($this->staffUser)->get(route('appeals.index', ['penalty' => $p->id]))->assertOk();

        $res->assertDontSee('PNL-T-030');
        $res->assertDontSee('// auto-open create-appeal modal', false);
        $res->assertSee("pcrmAlert('error'", false);
    }

    public function test_appeal_window_48_hours_boundary(): void
    {
        $ok  = $this->penalty($this->staffEmp, 'approved', 'PNL-T-110');
        $old = $this->penalty($this->staffEmp, 'approved', 'PNL-T-111');
        $ok->forceFill(['approved_at' => now()->subHours(47)->subMinutes(59)])->save();
        $old->forceFill(['approved_at' => now()->subHours(48)->subMinutes(1)])->save();

        $this->actingAs($this->staffUser)->post(route('appeals.store'), ['penalty_id' => $ok->id, 'reason' => 'x'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appeals', ['penalty_id' => $ok->id]);

        $this->actingAs($this->staffUser)->post(route('appeals.store'), ['penalty_id' => $old->id, 'reason' => 'x'])
            ->assertSessionHasErrors(['penalty_id' => 'Phiếu phạt đã quá 48 giờ kể từ khi được duyệt nên không thể khiếu nại.']);
        $this->assertDatabaseMissing('appeals', ['penalty_id' => $old->id]);

        // Legacy route cũng bị chặn
        $this->actingAs($this->staffUser)->post(route('penalties.appeal', $old), ['reason' => 'x'])->assertSessionHasErrors('reason');
    }

    public function test_expired_penalty_not_listed_and_prefill_flashes_error(): void
    {
        $old = $this->penalty($this->staffEmp, 'approved', 'PNL-T-120');
        $old->forceFill(['approved_at' => now()->subHours(49)])->save();

        $res = $this->actingAs($this->staffUser)->get(route('appeals.index', ['penalty' => $old->id]))->assertOk();
        $res->assertDontSee('value="' . $old->id . '"', false);
        $res->assertDontSee('// auto-open create-appeal modal', false);
        $res->assertSee("pcrmAlert('error'", false)->assertSee('48 gi\u1edd', false); // flash now() render trong JSON
    }

    public function test_reviewer_can_still_accept_after_window(): void
    {
        $p = $this->penalty($this->staffEmp, 'approved', 'PNL-T-130');
        $appeal = $this->pendingAppeal($p, $this->staffUser);
        $p->forceFill(['approved_at' => now()->subDays(10)])->save();

        $this->actingAs($this->reviewer)->post(route('appeals.accept', $appeal))->assertSessionHasNoErrors();
        $this->assertSame('accepted', $appeal->fresh()->status);
    }

    // ── Khiếu nại của thành viên liên đới ───────────────────────────────────

    /** Phiếu chính của otherEmp (10đ) + liên đới memberEmp (5đ) + staffEmp (3đ); điểm tháng đã bị trừ tương ứng. */
    private function jointPenalty(string $code = 'PNL-T-200'): Penalty
    {
        $p = $this->penalty($this->otherEmp, 'approved', $code, 10);
        PenaltyMember::create(['penalty_id' => $p->id, 'employee_id' => $this->memberEmp->id, 'points_deducted' => 5, 'money_deducted' => 0]);
        PenaltyMember::create(['penalty_id' => $p->id, 'employee_id' => $this->staffEmp->id, 'points_deducted' => 3, 'money_deducted' => 0]);
        $this->deduct($this->otherEmp, 10);
        $this->deduct($this->memberEmp, 5);
        $this->deduct($this->staffEmp, 3);

        return $p;
    }

    public function test_joint_member_can_create_appeal_and_outsider_cannot(): void
    {
        $p = $this->jointPenalty();
        $outsider = User::factory()->create();
        $outsider->assignRole('staff');
        Employee::create(['user_id' => $outsider->id, 'code' => 'EMP-X01', 'name' => 'Người ngoài', 'is_active' => true]);

        $this->actingAs($this->memberUser)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'Tôi không liên quan'])
            ->assertSessionHasNoErrors();
        $memberRow = PenaltyMember::where('penalty_id', $p->id)->where('employee_id', $this->memberEmp->id)->first();
        $this->assertDatabaseHas('appeals', ['penalty_id' => $p->id, 'appellant_id' => $this->memberUser->id, 'penalty_member_id' => $memberRow->id, 'status' => 'pending']);

        // Trùng pending của chính họ bị chặn; người liên đới khác vẫn khiếu nại được
        $this->actingAs($this->memberUser)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'lần 2'])->assertSessionHasErrors('penalty_id');
        $this->actingAs($this->staffUser)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'tôi cũng vậy'])->assertSessionHasNoErrors();
        $this->assertSame(2, Appeal::where('penalty_id', $p->id)->count());

        $this->actingAs($outsider)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'x'])->assertSessionHasErrors('penalty_id');
        $this->assertSame(2, Appeal::where('penalty_id', $p->id)->count());
    }

    public function test_joint_member_sees_penalty_in_modal_with_role_and_prefill_and_outsider_does_not(): void
    {
        $p = $this->jointPenalty('PNL-T-210');
        $outsider = User::factory()->create();
        $outsider->assignRole('staff');

        $res = $this->actingAs($this->memberUser)->get(route('appeals.index', ['penalty' => $p->id]))->assertOk();
        $res->assertSee('PNL-T-210 ·', false)->assertSee('Liên đới · -5 điểm', false);
        $res->assertSee('// auto-open create-appeal modal', false);
        $res->assertSee('value="' . $p->id . '" selected', false);

        $res = $this->actingAs($outsider)->get(route('appeals.index', ['penalty' => $p->id]))->assertOk();
        $res->assertDontSee('PNL-T-210');
        $res->assertSee("pcrmAlert('error'", false);
    }

    public function test_joint_member_accept_refunds_only_that_member_and_keeps_penalty(): void
    {
        $p = $this->jointPenalty();
        $this->actingAs($this->memberUser)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'x']);
        $appeal = Appeal::where('appellant_id', $this->memberUser->id)->firstOrFail();

        $this->actingAs($this->reviewer)->post(route('appeals.accept', $appeal))->assertSessionHasNoErrors();

        $this->assertSame('accepted', $appeal->fresh()->status);
        $this->assertSame('approved', $p->fresh()->status);
        $this->assertSame(100, $this->monthly($this->memberEmp)->final_score);
        $this->assertSame(90, $this->monthly($this->otherEmp)->final_score);
        $this->assertSame(97, $this->monthly($this->staffEmp)->final_score);
        $this->assertSame(1, EmployeeScore::where('reference_id', $p->id)->where('type', 'adjustment')->count());
        $this->assertNotNull(PenaltyMember::where('employee_id', $this->memberEmp->id)->first()->refunded_at);
        $this->assertNull(PenaltyMember::where('employee_id', $this->staffEmp->id)->first()->refunded_at);

        // Không accept lần 2 / không khiếu nại lại sau khi đã được hoàn
        $this->actingAs($this->reviewer)->post(route('appeals.accept', $appeal))->assertStatus(403);
        $this->actingAs($this->memberUser)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'lại'])->assertSessionHasErrors('penalty_id');
        $this->assertSame(1, Appeal::where('appellant_id', $this->memberUser->id)->count());
    }

    public function test_main_accept_after_member_refund_does_not_refund_member_twice(): void
    {
        $p = $this->jointPenalty();
        $this->actingAs($this->memberUser)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'x']);
        $this->actingAs($this->otherUser)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'chính']);
        $memberAppeal = Appeal::where('appellant_id', $this->memberUser->id)->firstOrFail();
        $mainAppeal = Appeal::where('appellant_id', $this->otherUser->id)->firstOrFail();

        $this->actingAs($this->reviewer)->post(route('appeals.accept', $memberAppeal))->assertSessionHasNoErrors();
        $this->actingAs($this->reviewer)->post(route('appeals.accept', $mainAppeal))->assertSessionHasNoErrors();

        $this->assertSame('revoked', $p->fresh()->status);
        $this->assertSame(100, $this->monthly($this->otherEmp)->final_score);
        $this->assertSame(100, $this->monthly($this->staffEmp)->final_score);
        $member = $this->monthly($this->memberEmp);
        $this->assertSame(100, $member->final_score);
        $this->assertSame(0, (int) $member->surplus_points);
        $this->assertSame(1, EmployeeScore::where('reference_id', $p->id)->where('employee_id', $this->memberEmp->id)->count());
        $this->assertSame(1, EmployeeScore::where('reference_id', $p->id)->where('employee_id', $this->staffEmp->id)->count());
    }

    public function test_manual_revoke_skips_already_refunded_member(): void
    {
        Permission::firstOrCreate(['name' => 'revoke-penalties']);
        Role::firstOrCreate(['name' => 'manager'])->givePermissionTo('revoke-penalties');
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $p = $this->jointPenalty('PNL-T-220');
        $this->actingAs($this->memberUser)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'x']);
        $this->actingAs($this->reviewer)->post(route('appeals.accept', Appeal::firstOrFail()))->assertSessionHasNoErrors();

        $this->actingAs($this->reviewer)->post(route('penalties.revoke', $p), ['revoked_reason' => 'Nhầm'])->assertSessionHasNoErrors();

        $this->assertSame(0, (int) $this->monthly($this->memberEmp)->surplus_points);
        $this->assertSame(1, EmployeeScore::where('reference_id', $p->id)->where('employee_id', $this->memberEmp->id)->count());
        $this->assertSame(100, $this->monthly($this->staffEmp)->final_score);
    }

    public function test_joint_member_appeal_respects_48h_window(): void
    {
        $p = $this->jointPenalty('PNL-T-230');
        $p->forceFill(['approved_at' => now()->subHours(48)->subMinutes(1)])->save();

        $this->actingAs($this->memberUser)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'x'])
            ->assertSessionHasErrors('penalty_id');

        $p->forceFill(['approved_at' => now()->subHours(47)->subMinutes(59)])->save();
        $this->actingAs($this->memberUser)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'x'])
            ->assertSessionHasNoErrors();
    }

    public function test_destroy_approved_penalty_does_not_refund_already_refunded_member(): void
    {
        foreach (['delete-penalties', 'delete-processed-penalties'] as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }
        $admin = User::factory()->create();
        $admin->givePermissionTo(['delete-penalties', 'delete-processed-penalties']);

        $p = $this->jointPenalty('PNL-T-240');
        $this->actingAs($this->memberUser)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'x']);
        $this->actingAs($this->reviewer)->post(route('appeals.accept', Appeal::firstOrFail()))->assertSessionHasNoErrors();
        $before = $this->monthly($this->memberEmp)->only(['final_score', 'deducted_points', 'surplus_points']);
        $this->assertSame(100, $before['final_score']);

        $this->actingAs($admin)->delete(route('penalties.destroy', $p))->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('penalties', ['id' => $p->id]);
        $this->assertSame($before, $this->monthly($this->memberEmp)->only(['final_score', 'deducted_points', 'surplus_points']));
        // Các người khác vẫn được hoàn như cũ khi xoá
        $this->assertSame(100, $this->monthly($this->otherEmp)->final_score);
        $this->assertSame(100, $this->monthly($this->staffEmp)->final_score);
    }

    public function test_destroy_revoked_penalty_after_main_accept_does_not_refund_again(): void
    {
        foreach (['delete-penalties', 'delete-processed-penalties'] as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }
        $admin = User::factory()->create();
        $admin->givePermissionTo(['delete-penalties', 'delete-processed-penalties']);

        $p = $this->penalty($this->staffEmp, 'approved', 'PNL-T-290', 10);
        $this->deduct($this->staffEmp, 10);
        $this->deduct($this->staffEmp, 7); // điểm trừ khác trong tháng: 83, hoàn 10 -> 93
        $appeal = $this->pendingAppeal($p, $this->staffUser);
        $this->actingAs($this->reviewer)->post(route('appeals.accept', $appeal))->assertSessionHasNoErrors();
        $before = $this->monthly($this->staffEmp)->only(['final_score', 'deducted_points', 'surplus_points']);
        $this->assertSame(93, $before['final_score']);

        $this->actingAs($admin)->delete(route('penalties.destroy', $p))->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('penalties', ['id' => $p->id]);
        $this->assertSame($before, $this->monthly($this->staffEmp)->only(['final_score', 'deducted_points', 'surplus_points']));
    }

    public function test_destroy_processed_penalty_requires_permission_by_locked_status(): void
    {
        Permission::firstOrCreate(['name' => 'delete-penalties']);
        $user = User::factory()->create();
        $user->givePermissionTo('delete-penalties');
        $p = $this->penalty($this->staffEmp, 'approved', 'PNL-T-295', 10);

        $this->actingAs($user)->delete(route('penalties.destroy', $p))->assertStatus(403);
        $this->assertDatabaseHas('penalties', ['id' => $p->id]);
    }

    public function test_accept_in_later_month_refunds_the_approved_month(): void
    {
        $approvedAt = now()->startOfMonth()->subDay(); // tháng trước
        $p = $this->penalty($this->staffEmp, 'approved', 'PNL-T-250', 10);
        $p->forceFill(['approved_at' => $approvedAt])->save();
        $old = MonthlyEmployeeScore::ensureExists($this->staffEmp->id, $approvedAt->month, $approvedAt->year);
        $old->deduct(10);
        $this->assertSame(90, $old->fresh()->final_score);
        $appeal = $this->pendingAppeal($p, $this->staffUser);

        $this->actingAs($this->reviewer)->post(route('appeals.accept', $appeal))->assertSessionHasNoErrors();

        $this->assertSame(100, $old->fresh()->final_score);
        $this->assertSame(0, MonthlyEmployeeScore::where('employee_id', $this->staffEmp->id)->where('month', now()->month)->where('year', now()->year)->count());
    }

    public function test_member_accept_does_not_close_main_pending_appeal(): void
    {
        $p = $this->jointPenalty('PNL-T-260');
        $this->actingAs($this->memberUser)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'x']);
        $this->actingAs($this->otherUser)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'chính']);

        $this->actingAs($this->reviewer)->post(route('appeals.accept', Appeal::where('appellant_id', $this->memberUser->id)->first()))->assertSessionHasNoErrors();

        $this->assertSame('pending', Appeal::where('appellant_id', $this->otherUser->id)->first()->status);
        $this->assertSame('approved', $p->fresh()->status);
    }

    public function test_main_accept_marks_refunded_member_appeal_accepted_and_notifies_acceptance(): void
    {
        $p = $this->jointPenalty('PNL-T-270');
        $this->actingAs($this->memberUser)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'x']);
        $this->actingAs($this->otherUser)->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'chính']);
        $mainAppeal = Appeal::where('appellant_id', $this->otherUser->id)->first();

        $this->actingAs($this->reviewer)->post(route('appeals.accept', $mainAppeal))->assertSessionHasNoErrors();

        $memberAppeal = Appeal::where('appellant_id', $this->memberUser->id)->first();
        $this->assertSame('accepted', $memberAppeal->status);
        $this->assertStringContainsString('điểm đã được hoàn', (string) $memberAppeal->reviewer_note);
        $this->assertSame(100, $this->monthly($this->memberEmp)->final_score);
        $this->assertSame(1, Notification::where('user_id', $this->memberUser->id)->where('type', 'appeal_accepted')->count());
        $this->assertSame(0, Notification::where('user_id', $this->memberUser->id)->where('type', 'appeal_rejected')->count());
    }

    public function test_accept_of_appeal_without_member_link_by_non_owner_is_blocked(): void
    {
        $p = $this->jointPenalty('PNL-T-280');
        // Khiếu nại của người liên đới nhưng penalty_member_id = null (mất liên kết) không được coi là khiếu nại chính
        $orphan = Appeal::create(['penalty_id' => $p->id, 'appellant_id' => $this->memberUser->id, 'reason' => 'x', 'status' => 'pending']);

        $this->actingAs($this->reviewer)->post(route('appeals.accept', $orphan))->assertStatus(403);

        $this->assertSame('approved', $p->fresh()->status);
        $this->assertSame(90, $this->monthly($this->otherEmp)->final_score);
    }

    // ── B. Quyền & phạm vi hiển thị cho nhân viên ───────────────────────────

    public function test_staff_only_sees_own_and_related_appeals(): void
    {
        $mine  = $this->penalty($this->staffEmp, 'approved', 'PNL-T-040');
        $theirs = $this->penalty($this->otherEmp, 'approved', 'PNL-T-041');
        $this->pendingAppeal($mine, $this->staffUser);
        $this->pendingAppeal($theirs, $this->otherUser);

        $this->actingAs($this->staffUser)->get(route('appeals.index'))
            ->assertOk()->assertSee('PNL-T-040')->assertDontSee('PNL-T-041');
    }

    public function test_joint_member_can_view_but_not_review(): void
    {
        $p = $this->penalty($this->otherEmp, 'approved', 'PNL-T-050');
        PenaltyMember::create(['penalty_id' => $p->id, 'employee_id' => $this->memberEmp->id, 'points_deducted' => 5, 'money_deducted' => 0]);
        $appeal = $this->pendingAppeal($p, $this->otherUser);

        $this->actingAs($this->memberUser)->get(route('appeals.index'))
            ->assertOk()->assertSee('PNL-T-050')->assertDontSee('Chấp nhận &amp; thu hồi phiếu', false);

        $this->actingAs($this->memberUser)->post(route('appeals.accept', $appeal))->assertStatus(403);
    }

    public function test_migration_grants_view_appeals_to_staff_and_team_leader_idempotently(): void
    {
        $staff = Role::firstOrCreate(['name' => 'staff']);
        $tl    = Role::firstOrCreate(['name' => 'team_leader']);
        $staff->revokePermissionTo('view-appeals');
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $migration = require database_path('migrations/2026_12_12_000001_grant_view_appeals_to_staff_and_team_leader.php');
        $migration->up();
        $migration->up(); // idempotent

        $this->assertTrue($staff->fresh()->hasPermissionTo('view-appeals'));
        $this->assertTrue($tl->fresh()->hasPermissionTo('view-appeals'));
        $this->assertFalse($staff->fresh()->hasPermissionTo('review-appeals'));
    }

    // ── C. Duyệt / từ chối ──────────────────────────────────────────────────

    public function test_accept_refunds_main_and_joint_member_once_and_blocks_second_accept(): void
    {
        $p = $this->penalty($this->staffEmp, 'approved', 'PNL-T-060', 10);
        PenaltyMember::create(['penalty_id' => $p->id, 'employee_id' => $this->memberEmp->id, 'points_deducted' => 5, 'money_deducted' => 0]);
        $this->deduct($this->staffEmp, 10);
        $this->deduct($this->memberEmp, 5);
        $this->assertSame(90, $this->monthly($this->staffEmp)->final_score);
        $this->assertSame(95, $this->monthly($this->memberEmp)->final_score);

        $appeal = $this->pendingAppeal($p, $this->staffUser);

        $this->actingAs($this->reviewer)->post(route('appeals.accept', $appeal))->assertSessionHasNoErrors();

        $this->assertSame('accepted', $appeal->fresh()->status);
        $this->assertSame('revoked', $p->fresh()->status);
        $this->assertSame(100, $this->monthly($this->staffEmp)->final_score);
        $this->assertSame(100, $this->monthly($this->memberEmp)->final_score);
        $this->assertSame(2, EmployeeScore::where('reference_id', $p->id)->where('type', 'adjustment')->count());
        $this->assertSame(1, Notification::where('user_id', $this->staffUser->id)->where('type', 'appeal_accepted')->count());

        // Duyệt lần 2: bị chặn, không hoàn điểm lần hai
        $this->actingAs($this->reviewer)->post(route('appeals.accept', $appeal))->assertStatus(403);
        $this->assertSame(100, $this->monthly($this->staffEmp)->final_score);
        $this->assertSame(2, EmployeeScore::where('reference_id', $p->id)->where('type', 'adjustment')->count());

        // Từ chối sau khi đã accept: bị chặn
        $this->actingAs($this->reviewer)->post(route('appeals.reject', $appeal), ['reviewer_note' => 'x'])->assertStatus(403);
        $this->assertSame('accepted', $appeal->fresh()->status);
    }

    public function test_accept_works_when_approved_at_is_null(): void
    {
        $p = $this->penalty($this->staffEmp, 'approved', 'PNL-T-070', 10);
        $p->forceFill(['approved_at' => null])->save();
        $this->deduct($this->staffEmp, 10);
        $appeal = $this->pendingAppeal($p, $this->staffUser);

        $this->actingAs($this->reviewer)->post(route('appeals.accept', $appeal))->assertSessionHasNoErrors();

        $this->assertSame('revoked', $p->fresh()->status);
        $this->assertSame(100, $this->monthly($this->staffEmp)->final_score);
    }

    public function test_reject_keeps_points_and_penalty_and_notifies_appellant(): void
    {
        $p = $this->penalty($this->staffEmp, 'approved', 'PNL-T-080', 10);
        $this->deduct($this->staffEmp, 10);
        $appeal = $this->pendingAppeal($p, $this->staffUser);

        $this->actingAs($this->reviewer)->post(route('appeals.reject', $appeal), ['reviewer_note' => 'Đúng quy định'])->assertSessionHasNoErrors();

        $appeal->refresh();
        $this->assertSame('rejected', $appeal->status);
        $this->assertSame($this->reviewer->id, $appeal->reviewer_id);
        $this->assertSame('approved', $p->fresh()->status);
        $this->assertSame(90, $this->monthly($this->staffEmp)->final_score);
        $this->assertSame(0, EmployeeScore::where('reference_id', $p->id)->count());
        $this->assertSame(1, Notification::where('user_id', $this->staffUser->id)->where('type', 'appeal_rejected')->count());

        // Reject lần 2 / accept sau reject đều bị chặn
        $this->actingAs($this->reviewer)->post(route('appeals.reject', $appeal), ['reviewer_note' => 'y'])->assertStatus(403);
        $this->actingAs($this->reviewer)->post(route('appeals.accept', $appeal))->assertStatus(403);
        $this->assertSame(90, $this->monthly($this->staffEmp)->final_score);
    }

    public function test_accept_closes_other_pending_appeals_of_same_penalty(): void
    {
        $p = $this->penalty($this->staffEmp, 'approved', 'PNL-T-090', 10);
        $this->deduct($this->staffEmp, 10);
        $first = $this->pendingAppeal($p, $this->staffUser);
        $second = $this->pendingAppeal($p, $this->otherUser); // dữ liệu cũ/trùng

        $this->actingAs($this->reviewer)->post(route('appeals.accept', $first))->assertSessionHasNoErrors();

        $second->refresh();
        $this->assertSame('rejected', $second->status);
        $this->assertStringContainsString('Hệ thống tự đóng', (string) $second->reviewer_note);
    }

    public function test_manual_revoke_closes_pending_appeals(): void
    {
        Permission::firstOrCreate(['name' => 'revoke-penalties']);
        Role::firstOrCreate(['name' => 'manager'])->givePermissionTo('revoke-penalties');
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $p = $this->penalty($this->staffEmp, 'approved', 'PNL-T-100', 10);
        $this->deduct($this->staffEmp, 10);
        $appeal = $this->pendingAppeal($p, $this->staffUser);

        $this->actingAs($this->reviewer)->post(route('penalties.revoke', $p), ['revoked_reason' => 'Nhầm người'])->assertSessionHasNoErrors();

        $this->assertSame('rejected', $appeal->fresh()->status);
        $this->assertSame('revoked', $p->fresh()->status);
        $this->assertSame(100, $this->monthly($this->staffEmp)->final_score);
        $this->assertSame(1, Notification::where('user_id', $this->staffUser->id)->where('type', 'appeal_rejected')->count());
    }

    public function test_user_without_review_permission_gets_403_on_accept_and_reject(): void
    {
        $p = $this->penalty($this->staffEmp);
        $appeal = $this->pendingAppeal($p, $this->staffUser);

        $this->actingAs($this->staffUser)->post(route('appeals.accept', $appeal))->assertStatus(403);
        $this->actingAs($this->staffUser)->post(route('appeals.reject', $appeal), ['reviewer_note' => 'x'])->assertStatus(403);
        $this->assertSame('pending', $appeal->fresh()->status);
    }

    // ── Unauthenticated ─────────────────────────────────────────────────────

    public function test_unauthenticated_requests_redirect_to_login(): void
    {
        $p = $this->penalty($this->staffEmp);
        $appeal = $this->pendingAppeal($p, $this->staffUser);

        $this->get(route('appeals.index'))->assertRedirect(route('login'));
        $this->post(route('appeals.store'), ['penalty_id' => $p->id, 'reason' => 'x'])->assertRedirect(route('login'));
        $this->post(route('appeals.accept', $appeal))->assertRedirect(route('login'));
        $this->post(route('appeals.reject', $appeal), ['reviewer_note' => 'x'])->assertRedirect(route('login'));
    }

    public function test_user_without_create_permission_gets_403_on_store(): void
    {
        $noPerm = User::factory()->create();

        $this->actingAs($noPerm)->post(route('appeals.store'), ['penalty_id' => 1, 'reason' => 'x'])->assertStatus(403);
    }
}
