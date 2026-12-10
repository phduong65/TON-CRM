<?php

namespace Tests\Unit\HrInbox;

use App\Models\AttendanceLog;
use App\Models\PayrollBranchSetting;
use App\Models\PayrollLine;
use App\Models\PayrollPeriod;
use App\Models\PayrollStaffingSheet;
use App\Models\Payslip;
use App\Models\PayslipQuestion;
use App\Models\TimesheetConfirmation;
use App\Models\User;
use App\Services\Hr\Inbox\Providers\PayrollAttendanceMismatchProvider;
use App\Services\Hr\Inbox\Providers\PayslipQuestionOpenProvider;
use Database\Seeders\PayrollPermissionsSeeder;

/** 2 provider bảng lương, phiếu lương (M6c). Hôm nay = 2026-11-18. Mô tả không chứa số tiền. */
class PayrollPayslipProvidersTest extends InboxTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PayrollPermissionsSeeder::class);
    }

    private int $months = 0;

    private function period(string $status = 'locked', array $o = [], string $month = '2026-10'): PayrollPeriod
    {
        $sheet = PayrollStaffingSheet::create(['branch_id' => $this->branch->id, 'period_start' => $month.'-01', 'status' => 'approved', 'source' => 'manual']);

        return PayrollPeriod::create($o + ['branch_id' => $this->branch->id, 'period_start' => $month.'-01', 'period_end' => $month.'-28', 'staffing_sheet_id' => $sheet->id,
            'status' => $status, 'locked_at' => '2026-11-10 08:00:00']);
    }

    private function line(PayrollPeriod $period)
    {
        $e = $this->emp();

        return PayrollLine::create(['period_id' => $period->id, 'employee_id' => $e->id, 'employee_code' => $e->code, 'employee_name' => $e->name]);
    }

    private function staff(): User
    {
        $user = User::factory()->create();
        $user->assignRole('staff');
        $this->emp(['user_id' => $user->id]);

        return $user;
    }

    // ---------------------------------------------------------------- PayrollAttendanceMismatchProvider

    public function test_locked_period_with_attendance_changed_after_lock_is_urgent(): void
    {
        $period = $this->period();
        $line = $this->line($period);
        AttendanceLog::create(['employee_id' => $line->employee_id, 'work_date' => '2026-10-05']);

        $tasks = $this->run_(PayrollAttendanceMismatchProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame("payroll_mismatch:{$period->id}", $tasks->first()->key);
        $this->assertSame('urgent', $tasks->first()->severity);
        $this->assertSame('payroll', (new PayrollAttendanceMismatchProvider)->category());
        $this->assertStringContainsString(route('payroll.reconcile', $period), (string) $tasks->first()->actionUrl);
        $this->assertDoesNotMatchRegularExpression('/\d{1,3}([.,]\d{3})+/', $tasks->first()->title.' '.$tasks->first()->description);
    }

    public function test_locked_period_without_later_changes_or_far_open_period_is_silent(): void
    {
        $locked = $this->period('locked', ['locked_at' => '2026-11-18 12:00:00']);
        AttendanceLog::create(['employee_id' => $this->line($locked)->employee_id, 'work_date' => '2026-10-05']);
        $this->assertCount(0, $this->run_(PayrollAttendanceMismatchProvider::class));

        PayrollPeriod::query()->delete();
        PayrollStaffingSheet::query()->delete();
        $open = $this->period('open', ['locked_at' => null]);
        $this->line($open);
        PayrollBranchSetting::create(['branch_id' => $this->branch->id, 'wage_region' => 'I', 'pay_day' => 28]);
        $this->assertCount(0, $this->run_(PayrollAttendanceMismatchProvider::class), 'Còn xa ngày trả lương thì chưa nhắc');
    }

    public function test_open_period_with_unconfirmed_timesheets_near_pay_day_is_urgent(): void
    {
        $open = $this->period('open', ['locked_at' => null]);
        $confirmed = $this->line($open);
        $this->line($open);
        TimesheetConfirmation::create(['employee_id' => $confirmed->employee_id, 'month' => 10, 'year' => 2026, 'status' => 'confirmed']);
        PayrollBranchSetting::create(['branch_id' => $this->branch->id, 'wage_region' => 'I', 'pay_day' => 20]);

        $tasks = $this->run_(PayrollAttendanceMismatchProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame('urgent', $tasks->first()->severity);
        $this->assertStringContainsString('1 nhân viên', $tasks->first()->description);
    }

    public function test_mismatch_is_hidden_without_view_payroll_permission(): void
    {
        $period = $this->period();
        AttendanceLog::create(['employee_id' => $this->line($period)->employee_id, 'work_date' => '2026-10-05']);

        $this->assertCount(0, $this->run_(PayrollAttendanceMismatchProvider::class, [], $this->staff()));
    }

    // ---------------------------------------------------------------- PayslipQuestionOpenProvider

    private function question(string $createdAt, string $status = 'open'): PayslipQuestion
    {
        $period = $this->period('approved', [], '2025-'.str_pad((string) (++$this->months), 2, '0', STR_PAD_LEFT));
        $line = $this->line($period);
        $slip = Payslip::create(['payroll_line_id' => $line->id, 'period_id' => $period->id, 'employee_id' => $line->employee_id, 'published_at' => '2026-11-01 08:00:00']);
        $q = PayslipQuestion::create(['payslip_id' => $slip->id, 'employee_id' => $line->employee_id, 'body' => 'Câu hỏi nội dung riêng tư', 'status' => $status]);
        $q->forceFill(['created_at' => $createdAt])->saveQuietly();

        return $q;
    }

    public function test_question_open_longer_than_threshold_is_listed(): void
    {
        $q = $this->question('2026-11-10 08:00:00');

        $tasks = $this->run_(PayslipQuestionOpenProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame("payslip_question:{$q->id}", $tasks->first()->key);
        $this->assertSame('payslip_question_open', $tasks->first()->type);
        $this->assertStringNotContainsString('riêng tư', $tasks->first()->title.$tasks->first()->description);
        $this->assertStringContainsString(route('payslips.show', $q->payslip_id), (string) $tasks->first()->actionUrl);
    }

    public function test_recent_or_answered_questions_are_not_listed(): void
    {
        $this->question('2026-11-18 08:00:00');
        $this->question('2026-11-01 08:00:00', 'answered');

        $this->assertCount(0, $this->run_(PayslipQuestionOpenProvider::class));
    }

    public function test_question_provider_is_hidden_without_permission_and_respects_branch(): void
    {
        $this->question('2026-11-10 08:00:00');

        $this->assertCount(0, $this->run_(PayslipQuestionOpenProvider::class, [], $this->staff()));
        $this->assertCount(1, $this->run_(PayslipQuestionOpenProvider::class, ['days' => 1]));
    }

    public function test_questions_of_revoked_or_lineless_payslips_are_not_listed(): void
    {
        $revoked = $this->question('2026-11-10 08:00:00');
        $revoked->payslip->update(['revoked_at' => now()]);
        $orphan = $this->question('2026-11-10 08:00:00');
        $orphan->payslip->line->delete();
        $live = $this->question('2026-11-10 08:00:00');

        $tasks = $this->run_(PayslipQuestionOpenProvider::class);

        $this->assertSame(["payslip_question:{$live->id}"], $tasks->pluck('key')->all());
    }
}
