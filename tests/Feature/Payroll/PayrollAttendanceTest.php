<?php

namespace Tests\Feature\Payroll;

use App\Models\AttendanceLog;
use App\Models\Holiday;
use App\Models\ShiftSchedule;
use Carbon\Carbon;

/** Số liệu chấm công đi vào bảng lương: tăng ca không trả hai lần, nghỉ giữa tháng, ngày lễ. Công chuẩn cố định 26, 8 giờ/ngày. */
class PayrollAttendanceTest extends PayrollTestCase
{
    private function prepare(array $employee = []): \App\Models\Employee
    {
        $this->seedParams();
        $this->setting($this->branchA);

        return $this->goodEmployee($employee);
    }

    private function calculate()
    {
        $this->approvedSheet();
        $period = $this->makePeriod();
        $this->periods()->calculate($period, $this->admin);

        return $this->firstLine($period->refresh());
    }

    public function test_overtime_is_not_paid_twice(): void
    {
        $e = $this->prepare();
        $day = '2026-11-04';
        $sch = ShiftSchedule::create(['employee_id' => $e->id, 'shift_id' => $this->shift()->id, 'work_date' => $day, 'status' => 'scheduled', 'assignment_type' => 'rotation']);
        AttendanceLog::create(['employee_id' => $e->id, 'shift_schedule_id' => $sch->id, 'work_date' => $day, 'check_in_at' => Carbon::parse($day)->setTime(8, 0),
            'check_out_at' => Carbon::parse($day)->setTime(17, 0), 'overtime_hours' => 4]);

        $line = $this->calculate();

        $this->assertSame('1.00', (string) $line->paid_days);
        $this->assertSame(384615, $line->money('base_pay')); // 10.000.000 x 1 / 26
        $this->assertSame(288462, $line->money('ot_pay')); // 4 giờ x 150%
        $this->assertSame('4.00', (string) $line->ot_hours_normal);
    }

    public function test_employee_who_resigned_mid_month_still_has_a_line_with_prorated_pay(): void
    {
        $e = $this->prepare();
        $this->work($e, ['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06', '2026-11-09', '2026-11-10']);
        $e->update(['is_active' => false, 'resigned_on' => '2026-11-10']);

        $line = $this->calculate();

        $this->assertSame($e->id, $line->employee_id);
        $this->assertSame('7.00', (string) $line->paid_days);
        $this->assertSame(2692308, $line->money('base_pay')); // 10.000.000 x 7 / 26
    }

    public function test_holiday_work_pays_holiday_day_and_holiday_rate_hours(): void
    {
        $e = $this->prepare();
        Holiday::create(['date' => '2026-11-04', 'name' => 'Lễ thử', 'is_paid' => true]);
        $this->work($e, ['2026-11-04']);

        $line = $this->calculate();

        $this->assertSame('1.00', (string) $line->holiday_days);
        $this->assertSame('1.00', (string) $line->holiday_worked_days);
        $this->assertSame('1.00', (string) $line->paid_days); // tiền ngày lễ
        $this->assertSame(384615, $line->money('base_pay'));
        $this->assertSame(1153846, $line->money('ot_pay')); // 8 giờ làm ngày lễ x 300%
    }

    public function test_standard_days_mode_schedule_counts_scheduled_days(): void
    {
        $e = $this->prepare();
        $this->setting($this->branchA, ['standard_days_mode' => 'schedule', 'standard_days_fixed' => null]);
        $this->work($e, $this->thirteenDays());

        $line = $this->calculate();

        $this->assertSame('13.00', (string) $line->standard_days);
        $this->assertSame(10000000, $line->money('base_pay'));
    }

    public function test_night_window_parameter_is_required_when_night_premium_is_enabled(): void
    {
        $e = $this->prepare();
        $this->setting($this->branchA, ['night_premium_enabled' => true]);
        $this->work($e, ['2026-11-04']);
        \App\Models\PayrollParameter::where('key', 'night.window')->delete();
        $this->approvedSheet();
        $period = $this->makePeriod();

        $this->expectException(\App\Services\Hr\Payroll\Exceptions\MissingPayrollParameter::class);
        $this->periods()->calculate($period, $this->admin);
    }
}
