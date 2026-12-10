<?php

namespace Tests\Feature\Payroll;

use App\Mail\PayslipPublishedMail;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\PayrollStaffingSheet;
use App\Models\Payslip;
use App\Models\PayslipQuestion;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/** Hồi quy vòng 2 của Reviewer M6c. */
class PayrollRound2Test extends PayrollTestCase
{
    private function leave(\App\Models\Employee $e, string $from, string $to): void
    {
        LeaveRequest::create(['code' => 'LR-'.(++$this->seq), 'employee_id' => $e->id, 'date_from' => $from, 'date_to' => $to, 'type' => 'annual', 'reason' => 'x', 'status' => 'approved']);
    }

    // ------------------------------------------------------------------ nghỉ phép trùng ngày lễ

    public function test_annual_leave_over_a_paid_holiday_is_paid_once_not_twice(): void
    {
        $this->seedParams();
        $this->setting($this->branchA);
        $e = $this->goodEmployee();
        Holiday::create(['date' => '2026-11-04', 'name' => 'Lễ thử', 'is_paid' => true]);
        // Nghỉ phép nối ngày lễ: thứ Hai đến thứ Sáu, trong đó thứ Tư là lễ có lương.
        $this->leave($e, '2026-11-02', '2026-11-06');
        $this->approvedSheet();
        $period = $this->makePeriod();
        $this->periods()->calculate($period, $this->admin);
        $line = $this->firstLine($period->refresh());

        $this->assertSame('1.00', (string) $line->holiday_days);
        $this->assertSame('4.00', (string) $line->paid_leave_days, 'Chỉ 4 ngày phép có lương, ngày lễ không tính thêm vào phép');
        $this->assertSame('5.00', (string) $line->paid_days);
        $this->assertSame(1923077, $line->money('base_pay')); // 10.000.000 x 5 / 26
    }

    public function test_single_day_leave_on_a_paid_holiday_counts_only_as_holiday(): void
    {
        $this->seedParams();
        $this->setting($this->branchA);
        $e = $this->goodEmployee();
        Holiday::create(['date' => '2026-11-04', 'name' => 'Lễ thử', 'is_paid' => true]);
        $this->leave($e, '2026-11-04', '2026-11-04');
        $this->approvedSheet();
        $period = $this->makePeriod();
        $this->periods()->calculate($period, $this->admin);

        $this->assertSame('1.00', (string) $this->firstLine($period->refresh())->paid_days);
    }

    public function test_leave_on_a_weekly_rest_day_holiday_keeps_old_behaviour(): void
    {
        $this->seedParams();
        $this->setting($this->branchA);
        $e = $this->goodEmployee();
        Holiday::create(['date' => '2026-11-07', 'name' => 'Lễ cuối tuần', 'is_paid' => true]); // thứ Bảy: nghỉ tuần của khối văn phòng
        $this->leave($e, '2026-11-07', '2026-11-07');
        $this->approvedSheet();
        $period = $this->makePeriod();
        $this->periods()->calculate($period, $this->admin);
        $line = $this->firstLine($period->refresh());

        $this->assertSame('0.00', (string) $line->holiday_days);
        $this->assertSame('1.00', (string) $line->paid_leave_days);
    }

    public function test_builder_keeps_legacy_leave_keys_and_adds_overlap_keys(): void
    {
        $e = $this->emp();
        Holiday::create(['date' => '2026-11-04', 'name' => 'Lễ thử', 'is_paid' => true]);
        $this->leave($e, '2026-11-02', '2026-11-06');
        $builder = new \App\Services\AttendanceTimesheetBuilder;
        $from = Carbon::parse('2026-11-01');
        $to = Carbon::parse('2026-11-30');

        $legacy = $builder->build($from, $to, null, null, $e->id)['rows']->first()['summary'];
        $pay = $builder->build($from, $to, null, null, $e->id, null, ['payroll_breakdown' => true])['rows']->first()['summary'];

        $this->assertEquals(5.0, $legacy['paid_leave_days']);
        $this->assertArrayNotHasKey('paid_leave_on_holiday', $legacy);
        $this->assertEquals(5.0, $pay['paid_leave_days']);
        $this->assertEquals(1.0, $pay['paid_leave_on_holiday']);
        $this->assertEquals(4.0, $pay['leave_days_by_type']['annual']);
        $this->assertSame(1, $pay['holiday_applicable_days']);
    }

    // ------------------------------------------------------------------ câu hỏi của phiếu đã thu hồi

    private function publishedWithQuestion()
    {
        $period = $this->calculatedPeriod();
        $employee = $this->firstLine($period)->employee;
        $owner = $this->userWithRole('staff');
        $employee->update(['user_id' => $owner->id, 'email' => 'nv@example.test']);
        $this->periods()->lock($period, $this->admin);
        $this->periods()->approve($period, $this->director);
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        $slip = Payslip::firstOrFail();
        $this->actingAs($owner)->post(route('my-payslips.ask', $slip), ['body' => 'Câu hỏi sẽ bị thu hồi']);

        return [$period->refresh(), $slip, $owner];
    }

    public function test_questions_of_revoked_payslips_are_not_listed_for_hr(): void
    {
        [$period, $slip] = $this->publishedWithQuestion();
        $this->actingAs($this->hr)->get(route('payslips.index'))->assertSee('Câu hỏi sẽ bị thu hồi');

        $this->periods()->reopen($period, $this->admin, 'sửa');

        $this->actingAs($this->hr)->get(route('payslips.index'))->assertDontSee('Câu hỏi sẽ bị thu hồi');
        $this->assertSame(1, PayslipQuestion::count(), 'Lịch sử câu hỏi vẫn được giữ');
    }

    public function test_questions_of_payslips_that_lost_their_line_are_not_listed(): void
    {
        [, $slip] = $this->publishedWithQuestion();
        $slip->line->delete();

        $this->actingAs($this->hr)->get(route('payslips.index'))->assertDontSee('Câu hỏi sẽ bị thu hồi');
    }

    // ------------------------------------------------------------------ email: trạng thái đang gửi

    private function emailReady(): array
    {
        [$period, $slip] = $this->publishedWithQuestion();
        PayslipQuestion::query()->delete();

        return [$period, $slip];
    }

    public function test_successful_send_sets_emailed_at_and_clears_the_claim(): void
    {
        [$period, $slip] = $this->emailReady();
        Mail::fake();

        $this->actingAs($this->hr)->post(route('payslips.email', $period));

        $slip->refresh();
        $this->assertNotNull($slip->emailed_at);
        $this->assertNull($slip->email_claimed_at);
        Mail::assertSent(PayslipPublishedMail::class, 1);
    }

    public function test_a_fresh_claim_blocks_resend_but_an_expired_claim_is_retried(): void
    {
        [$period, $slip] = $this->emailReady();
        Mail::fake();

        $slip->update(['email_claimed_at' => now()->subMinutes(5)]);
        $this->actingAs($this->hr)->post(route('payslips.email', $period));
        Mail::assertNothingSent();
        $this->assertNull($slip->refresh()->emailed_at);

        $slip->update(['email_claimed_at' => now()->subMinutes(11)]);
        $this->actingAs($this->hr)->post(route('payslips.email', $period));
        Mail::assertSent(PayslipPublishedMail::class, 1);
        $this->assertNotNull($slip->refresh()->emailed_at);
    }

    public function test_failed_send_leaves_slip_retryable_and_never_marks_it_emailed(): void
    {
        [$period, $slip] = $this->emailReady();
        $pending = \Mockery::mock(PendingMail::class);
        $pending->shouldReceive('send')->andThrow(new \RuntimeException('SMTP chết'));
        Mail::shouldReceive('to')->andReturn($pending);

        $this->actingAs($this->hr)->post(route('payslips.email', $period));

        $slip->refresh();
        $this->assertNull($slip->emailed_at);
        $this->assertNull($slip->email_claimed_at);
        $this->assertStringContainsString('SMTP', $slip->email_error);
    }

    // ------------------------------------------------------------------ in cả kỳ đã chi trả

    public function test_print_period_accepts_paid_periods_and_shows_the_button(): void
    {
        [$period] = $this->emailReady();
        $period->update(['status' => 'paid']);

        $this->actingAs($this->hr)->get(route('payslips.print-period', $period))->assertOk();
        $this->actingAs($this->hr)->get(route('payroll.show', ['period' => $period, 'tab' => 'payslips']))->assertSee('In tất cả phiếu');
    }

    // ------------------------------------------------------------------ giờ chuẩn ở cơ cấu, tải file, rollback

    public function test_staffing_sheet_without_standard_hours_warns_instead_of_assuming_a_number(): void
    {
        $this->seedParams();
        $this->setting($this->branchA, ['standard_hours_per_day' => 0]);
        $e = $this->goodEmployee();
        $service = app(\App\Services\Hr\Payroll\StaffingSheetService::class);
        $sheet = $service->create($this->branchA, Carbon::parse('2026-11-01'), 'contracts', $this->admin);

        $this->assertTrue($service->context($sheet)['hoursMissing']);
        $this->assertSame('0', $service->context($sheet)['hours']);

        $line = $sheet->lines()->first();
        $service->updateLine($line, ['pay_basis' => 'hourly', 'base_salary' => 0, 'performance_salary' => 0, 'hourly_rate' => 30000, 'insured_salary' => 0,
            'is_insured' => false, 'pit_method' => 'progressive', 'dependents_count' => 0], $this->admin);

        $this->assertContains('standard_hours_missing', $line->refresh()->warnings);
        $this->actingAs($this->admin)->get(route('payroll-staffing.show', $sheet))->assertOk();
    }

    public function test_staffing_export_is_not_cacheable(): void
    {
        $this->seedParams();
        $this->setting($this->branchA);
        $this->goodEmployee();
        $sheet = app(\App\Services\Hr\Payroll\StaffingSheetService::class)->create($this->branchA, Carbon::parse('2026-11-01'), 'contracts', $this->admin);

        $response = $this->actingAs($this->admin)->get(route('payroll-staffing.export', $sheet));

        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
    }

    public function test_migration_000018_can_be_rolled_back_even_with_orphan_payslips(): void
    {
        [, $slip] = $this->publishedWithQuestion();
        $slip->line->delete();
        $this->assertNull($slip->refresh()->payroll_line_id);

        $migration = require base_path('database/migrations/2026_12_01_000018_make_payslips_line_nullable_keep_history.php');
        $migration->down();

        $this->assertSame(0, DB::table('payslips')->count());
        $this->assertSame(0, DB::table('payslip_questions')->count());
        $migration->up();
        $this->assertTrue(Schema::hasColumn('payslips', 'payroll_line_id'));
    }
}
