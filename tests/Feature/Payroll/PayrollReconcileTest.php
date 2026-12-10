<?php

namespace Tests\Feature\Payroll;

use App\Models\AttendanceLog;
use App\Models\TimesheetConfirmation;
use App\Services\Hr\Payroll\PayrollReconciliationService;
use Carbon\Carbon;

class PayrollReconcileTest extends PayrollTestCase
{
    private function rows(\App\Models\PayrollPeriod $period): array
    {
        return collect(app(PayrollReconciliationService::class)->compare($period)['rows'])->groupBy('type')->map->count()->all();
    }

    public function test_clean_period_has_no_mismatch(): void
    {
        $period = $this->calculatedPeriod();

        $this->assertSame(['timesheet_unconfirmed' => 1], $this->rows($period));
    }

    public function test_extra_attendance_after_calculation_shows_days_mismatch(): void
    {
        $period = $this->calculatedPeriod();
        $employee = $this->firstLine($period)->employee;
        $this->work($employee, ['2026-11-19', '2026-11-20']);

        $this->assertSame(1, $this->rows($period)['paid_days_mismatch'] ?? 0);
    }

    public function test_mismatch_below_threshold_is_ignored(): void
    {
        $period = $this->calculatedPeriod();
        $this->work($this->firstLine($period)->employee, ['2026-11-19']);

        $this->assertArrayHasKey('paid_days_mismatch', $this->rows($period));
        $this->setting($this->branchA, ['attendance_mismatch_threshold_days' => 3]);
        $this->assertArrayNotHasKey('paid_days_mismatch', $this->rows($period));
    }

    public function test_employee_with_attendance_but_without_line_is_listed(): void
    {
        $period = $this->calculatedPeriod();
        $stranger = $this->goodEmployee();
        $this->work($stranger, ['2026-11-05']);

        $this->assertSame(1, $this->rows($period)['attendance_without_line'] ?? 0);
    }

    public function test_line_without_attendance_is_listed(): void
    {
        $period = $this->calculatedPeriod();
        AttendanceLog::query()->delete();

        $this->assertSame(1, $this->rows($period)['line_without_attendance'] ?? 0);
    }

    public function test_confirmed_timesheet_clears_the_unconfirmed_signal(): void
    {
        $period = $this->calculatedPeriod();
        $this->confirmTimesheet($this->firstLine($period)->employee);

        $this->assertArrayNotHasKey('timesheet_unconfirmed', $this->rows($period));
    }

    public function test_locked_period_flags_attendance_changed_after_lock(): void
    {
        $period = $this->calculatedPeriod();
        $this->periods()->lock($period, $this->admin);
        $service = app(PayrollReconciliationService::class);
        $this->assertFalse($service->compare($period->refresh())['changed_after_lock']);

        Carbon::setTestNow('2026-12-06 09:00:00');
        AttendanceLog::query()->update(['check_out_at' => '2026-11-02 18:00:00']);

        $this->assertTrue($service->compare($period->refresh())['changed_after_lock']);
        $this->actingAs($this->hr)->get(route('payroll.reconcile', $period))->assertOk()->assertSee('Chấm công thay đổi sau khi chốt');
    }

    public function test_timesheet_confirmation_change_after_lock_is_detected(): void
    {
        $period = $this->calculatedPeriod();
        $this->confirmTimesheet($this->firstLine($period)->employee);
        $this->periods()->lock($period, $this->admin);
        Carbon::setTestNow('2026-12-06 09:00:00');
        TimesheetConfirmation::query()->update(['is_proxy_confirmed' => false]);

        $this->assertTrue(app(PayrollReconciliationService::class)->compare($period->refresh())['changed_after_lock']);
    }

    public function test_reconcile_page_does_not_change_stored_numbers(): void
    {
        $period = $this->calculatedPeriod();
        $net = $this->firstLine($period)->money('net');
        $this->work($this->firstLine($period)->employee, ['2026-11-19', '2026-11-20']);

        $this->actingAs($this->hr)->get(route('payroll.reconcile', $period))->assertOk()->assertSee('Lệch ngày công');

        $this->assertSame($net, $this->firstLine($period)->money('net'));
    }
}
