<?php

namespace Tests\Feature\Payroll;

use App\Models\PayrollStaffingSheet;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/** Nhật ký lương/bảo hiểm phải theo phạm vi chi nhánh; xoá cơ cấu đã có kỳ lương phải báo lỗi thân thiện. */
class PayrollActivityLogScopeTest extends PayrollTestCase
{
    private function logFor(string $description, ?int $branchId, string $log = 'payroll'): void
    {
        $props = $branchId === null ? ['x' => 1] : ['branch_id' => $branchId];
        activity()->useLog($log)->withProperties($props)->log($description);
    }

    private function viewer(User $user): User
    {
        Permission::firstOrCreate(['name' => 'view-activity-log', 'guard_name' => 'web']);
        $user->givePermissionTo('view-activity-log');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    public function test_branch_director_sees_only_own_branch_payroll_logs(): void
    {
        $this->logFor('log_branch_a', $this->branchA->id);
        $this->logFor('log_branch_b', $this->branchB->id);
        $this->logFor('log_no_branch', null);
        $this->logFor('log_insurance_b', $this->branchB->id, 'insurance');

        $this->actingAs($this->viewer($this->director))->get(route('activity.log'))->assertOk()
            ->assertSee('log_branch_a')->assertDontSee('log_branch_b')->assertDontSee('log_no_branch')->assertDontSee('log_insurance_b');
    }

    public function test_admin_sees_every_payroll_log(): void
    {
        $this->logFor('log_branch_a', $this->branchA->id);
        $this->logFor('log_branch_b', $this->branchB->id);
        $this->logFor('log_no_branch', null);

        $this->actingAs($this->viewer($this->admin))->get(route('activity.log'))->assertOk()
            ->assertSee('log_branch_a')->assertSee('log_branch_b')->assertSee('log_no_branch');
    }

    public function test_user_without_payroll_permission_sees_no_payroll_logs(): void
    {
        $this->logFor('log_branch_a', $this->branchA->id);
        $this->logFor('log_other', null, 'general');

        $this->actingAs($this->viewer($this->manager))->get(route('activity.log'))->assertOk()
            ->assertDontSee('log_branch_a')->assertSee('log_other');
    }

    public function test_staffing_sheet_logs_carry_branch_id(): void
    {
        $this->seedParams();
        $this->calculatedPeriod();
        $logs = Activity::where('log_name', 'payroll')->get();
        $this->assertGreaterThan(0, $logs->count());
        $this->assertSame(0, $logs->filter(fn ($a) => ($a->properties['branch_id'] ?? null) === null)->count());
    }

    public function test_staffing_sheet_used_by_a_period_cannot_be_deleted(): void
    {
        $this->seedParams();
        $period = $this->calculatedPeriod();
        $sheet = PayrollStaffingSheet::findOrFail($period->staffing_sheet_id);
        // Mở lại về bản nháp trực tiếp để chỉ kiểm tra chặn xoá theo kỳ lương tham chiếu.
        $sheet->forceFill(['status' => 'draft'])->save();

        $this->actingAs($this->admin)->delete(route('payroll-staffing.destroy', $sheet))
            ->assertRedirect(route('payroll-staffing.index'))->assertSessionHas('error', 'Cơ cấu đã được dùng cho kỳ lương, không thể xoá.');
        $this->assertNotNull(PayrollStaffingSheet::find($sheet->id));
    }
}
