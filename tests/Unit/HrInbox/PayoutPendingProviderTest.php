<?php

namespace Tests\Unit\HrInbox;

use App\Models\Branch;
use App\Models\PayrollBranchSetting;
use App\Models\PayrollLine;
use App\Models\PayrollPayoutBatch;
use App\Models\PayrollPayoutLine;
use App\Models\PayrollPeriod;
use App\Models\PayrollStaffingSheet;
use App\Models\User;
use App\Services\Hr\Inbox\HrInboxService;
use App\Services\Hr\Inbox\Providers\PayoutPendingProvider;
use Database\Seeders\PayoutPermissionsSeeder;

/** Provider "kỳ đã duyệt chưa chi hết" (M6d). Hôm nay = 2026-11-18. Mô tả không chứa số tiền hay số tài khoản. */
class PayoutPendingProviderTest extends InboxTestCase
{
    private const NET = 12345678;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PayoutPermissionsSeeder::class);
        PayrollBranchSetting::create(['branch_id' => $this->branch->id, 'wage_region' => 'I', 'pay_day' => 5]);
    }

    private function period(string $status = 'approved', string $month = '2026-10', ?Branch $branch = null): PayrollPeriod
    {
        $branch ??= $this->branch;
        $sheet = PayrollStaffingSheet::create(['branch_id' => $branch->id, 'period_start' => $month.'-01', 'status' => 'approved', 'source' => 'manual']);

        return PayrollPeriod::create(['branch_id' => $branch->id, 'period_start' => $month.'-01', 'period_end' => $month.'-28', 'staffing_sheet_id' => $sheet->id, 'status' => $status]);
    }

    private function line(PayrollPeriod $period, int $net = self::NET): PayrollLine
    {
        $e = $this->emp();

        return PayrollLine::create(['period_id' => $period->id, 'employee_id' => $e->id, 'employee_code' => $e->code, 'employee_name' => $e->name, 'net' => $net]);
    }

    private function batch(PayrollPeriod $period, string $status, PayrollLine ...$lines): PayrollPayoutBatch
    {
        $batch = PayrollPayoutBatch::create(['period_id' => $period->id, 'branch_id' => $period->branch_id, 'code' => 'CL-T-'.PayrollPayoutBatch::count(), 'type' => 'bank',
            'status' => $status, 'person_count' => count($lines), 'total_amount' => self::NET * count($lines)]);
        foreach ($lines as $l) {
            PayrollPayoutLine::create(['batch_id' => $batch->id, 'payroll_line_id' => $l->id, 'employee_id' => $l->employee_id, 'amount' => self::NET, 'bank_account' => 'SECRET-ACC-9999',
                'bank_account_last4' => '9999', 'active_line_key' => $status === 'void' ? null : $l->id]);
        }

        return $batch;
    }

    private function viewer(Branch $branch): User
    {
        $u = User::factory()->create();
        $u->givePermissionTo(['view-payouts', 'view-hr-team']);
        $team = \App\Models\Team::firstOrCreate(['branch_id' => $branch->id, 'code' => 'TV'.$branch->id], ['name' => 'Team V'.$branch->id, 'is_active' => true, 'is_office' => true]);
        $this->emp(['user_id' => $u->id, 'branch_id' => $branch->id, 'team_id' => $team->id]);

        return $u;
    }

    public function test_approved_period_without_batch_past_pay_day_is_reported_without_money(): void
    {
        $period = $this->period();
        $this->line($period);
        $this->line($period);

        $tasks = $this->run_(PayoutPendingProvider::class);

        $this->assertCount(1, $tasks);
        $task = $tasks[0];
        $this->assertSame('payout_pending:'.$period->id, $task->key);
        $this->assertSame('urgent', $task->severity);
        $this->assertStringContainsString('Chưa lập bảng chi lương', $task->description);
        $this->assertStringContainsString('Còn 2 nhân viên', $task->description);
        $this->assertStringContainsString('05/11/2026', $task->description);
        $this->assertStringContainsString('payouts', (string) $task->actionUrl);
        $this->assertSame('view-payouts', $task->actionPermission);
        foreach ([$task->title, $task->description, $task->basis] as $text) {
            $this->assertStringNotContainsString((string) self::NET, $text);
            $this->assertStringNotContainsString('12.345.678', $text);
        }
        $this->assertNotNull((new HrInboxService)->find($this->admin, $task->key));
    }

    public function test_partially_paid_period_still_reports_and_mentions_existing_batch(): void
    {
        $period = $this->period();
        $a = $this->line($period);
        $this->line($period);
        $this->batch($period, 'paid', $a);

        $tasks = $this->run_(PayoutPendingProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertStringContainsString('Đã có bảng chi', $tasks[0]->description);
        $this->assertStringContainsString('Còn 1 nhân viên', $tasks[0]->description);
        $this->assertStringNotContainsString('SECRET-ACC', $tasks[0]->description);
    }

    public function test_nothing_when_fully_paid(): void
    {
        $period = $this->period();
        $l = $this->line($period);
        $this->batch($period, 'paid', $l);

        $this->assertCount(0, $this->run_(PayoutPendingProvider::class));
    }

    public function test_nothing_when_not_yet_due_or_within_grace_days(): void
    {
        $this->line($this->period());
        $this->assertCount(1, $this->run_(PayoutPendingProvider::class));
        $this->assertCount(0, $this->run_(PayoutPendingProvider::class, ['days' => 60]));

        PayrollBranchSetting::where('branch_id', $this->branch->id)->update(['pay_day' => 28]);
        $this->assertCount(0, $this->run_(PayoutPendingProvider::class));
    }

    public function test_ignores_periods_not_approved_without_pay_day_and_lines_without_net(): void
    {
        foreach (['open', 'locked', 'paid'] as $i => $status) {
            $this->line($this->period($status, '2026-0'.(1 + $i)));
        }
        $zero = $this->period('approved', '2026-08');
        $this->line($zero, 0);
        $this->assertCount(0, $this->run_(PayoutPendingProvider::class));

        $this->line($this->period('approved', '2026-07'));
        PayrollBranchSetting::where('branch_id', $this->branch->id)->update(['pay_day' => null]);
        $this->assertCount(0, $this->run_(PayoutPendingProvider::class));
    }

    public function test_void_batch_does_not_count_as_paid(): void
    {
        $period = $this->period();
        $l = $this->line($period);
        $this->batch($period, 'void', $l);

        $tasks = $this->run_(PayoutPendingProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertStringContainsString('Chưa lập bảng chi lương', $tasks[0]->description);
    }

    public function test_only_people_with_view_payouts_in_branch_scope_see_it(): void
    {
        $this->line($this->period());
        $other = Branch::create(['name' => 'Branch B', 'code' => 'BB', 'is_active' => true]);
        $staff = User::factory()->create();
        $staff->assignRole('staff');
        $this->emp(['user_id' => $staff->id]);

        $this->assertCount(0, $this->run_(PayoutPendingProvider::class, [], $staff));
        $this->assertCount(0, $this->run_(PayoutPendingProvider::class, [], $this->viewer($other)));
        $this->assertCount(1, $this->run_(PayoutPendingProvider::class, [], $this->viewer($this->branch)));
    }
}
