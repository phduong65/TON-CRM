<?php

namespace Tests\Unit;

use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Services\AttendanceTimesheetBuilder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AttendanceTimesheetBuilderPayrollBreakdownTest extends TestCase
{
    use RefreshDatabase;

    private const NIGHT = ['from' => '22:00', 'to' => '06:00'];

    private function makeEmployee(array $attrs = []): Employee
    {
        return Employee::create($attrs + [
            'code' => 'EMP-' . uniqid(),
            'name' => 'Test Employee',
            'is_active' => true,
            'is_office' => true,
        ]);
    }

    private function makeShift(string $start = '08:00', string $end = '17:00', int $break = 60): Shift
    {
        return Shift::create([
            'code' => 'CA-' . uniqid(), 'name' => 'Ca', 'start_time' => $start, 'end_time' => $end,
            'break_minutes' => $break, 'shift_type' => 'fulltime', 'standard_work_hours' => 8, 'work_mode' => 'onsite',
        ]);
    }

    private function schedule(Employee $e, Shift $s, Carbon $day): ShiftSchedule
    {
        return ShiftSchedule::create([
            'employee_id' => $e->id, 'shift_id' => $s->id,
            'work_date' => $day->toDateString(), 'status' => 'scheduled', 'assignment_type' => 'rotation',
        ]);
    }

    private function summary(Employee $e, Carbon $from, Carbon $to, array $options = []): array
    {
        $options += ['payroll_breakdown' => true, 'night_window' => self::NIGHT];
        $data = (new AttendanceTimesheetBuilder())->build($from, $to, null, null, $e->id, null, $options);

        return $data['rows']->firstWhere('employee.id', $e->id)['summary'];
    }

    public function test_overtime_on_scheduled_day_is_separated_from_regular_workdays(): void
    {
        $e = $this->makeEmployee();
        $day = Carbon::parse('2026-03-04'); // Thứ 4
        $sch = $this->schedule($e, $this->makeShift(), $day);
        AttendanceLog::create([
            'employee_id' => $e->id, 'shift_schedule_id' => $sch->id, 'work_date' => $day->toDateString(),
            'check_in_at' => $day->copy()->setTime(8, 0), 'check_out_at' => $day->copy()->setTime(17, 0),
            'overtime_hours' => 4,
        ]);

        $s = $this->summary($e, $day, $day);

        $this->assertEquals(1.5, $s['actual_workdays']);
        $this->assertEquals(0.5, $s['ot_workdays']);
        $this->assertEquals(0.5, $s['ot_workdays_normal']);
        $this->assertEquals(0.0, $s['ot_workdays_rest']);
        $this->assertEquals(0.0, $s['ot_workdays_holiday']);
        $this->assertEquals(1.0, round($s['actual_workdays'] - $s['ot_workdays'], 2));
        $this->assertEquals(4.0, $s['ot_hours_normal']);
        $this->assertEquals(0.0, $s['ot_hours_rest']);
        $this->assertEquals(0.0, $s['ot_hours_holiday']);
        $this->assertEquals($s['worked_hours'], $s['regular_hours']);
    }

    public function test_overtime_on_day_without_schedule_is_rest(): void
    {
        $e = $this->makeEmployee();
        $day = Carbon::parse('2026-03-04');
        AttendanceLog::create([
            'employee_id' => $e->id, 'work_date' => $day->toDateString(), 'overtime_hours' => 4,
        ]);

        $s = $this->summary($e, $day, $day);

        $this->assertEquals(4.0, $s['ot_hours_rest']);
        $this->assertEquals(0.0, $s['ot_hours_normal']);
        $this->assertEquals(0.5, $s['ot_workdays_rest']);
        $this->assertEquals(0.5, $s['actual_workdays']);
    }

    public function test_overtime_on_applicable_paid_holiday_is_holiday(): void
    {
        $e = $this->makeEmployee();
        $day = Carbon::parse('2026-03-04');
        Holiday::create(['date' => $day->toDateString(), 'name' => 'Lễ', 'is_paid' => true]);
        $sch = $this->schedule($e, $this->makeShift(), $day);
        AttendanceLog::create([
            'employee_id' => $e->id, 'shift_schedule_id' => $sch->id, 'work_date' => $day->toDateString(),
            'check_in_at' => $day->copy()->setTime(8, 0), 'check_out_at' => $day->copy()->setTime(17, 0),
            'overtime_hours' => 4,
        ]);

        $s = $this->summary($e, $day, $day);

        $this->assertEquals(1.5, $s['holiday_workdays']);
        $this->assertEquals(0.0, $s['actual_workdays']);
        $this->assertEquals(0.5, $s['ot_workdays_holiday']);
        $this->assertEquals(4.0, $s['ot_hours_holiday']);
        $this->assertEquals(0.0, $s['ot_hours_normal']);
        $this->assertEquals(8.0, $s['holiday_worked_hours']);
        $this->assertEquals(1, $s['holiday_applicable_days']);
    }

    public function test_resigned_employee_included_only_when_employee_ids_given(): void
    {
        $e = $this->makeEmployee(['is_active' => false]);
        $from = Carbon::parse('2026-03-01');
        $to = Carbon::parse('2026-03-31');
        $builder = new AttendanceTimesheetBuilder();

        $without = $builder->build($from, $to, null, null, null);
        $this->assertNull($without['rows']->firstWhere('employee.id', $e->id));

        $with = $builder->build($from, $to, null, null, null, null, ['employee_ids' => [$e->id]]);
        $this->assertNotNull($with['rows']->firstWhere('employee.id', $e->id));
        $this->assertCount(1, $with['rows']);
    }

    public function test_sick_leave_goes_to_by_type_and_still_counts_as_unpaid(): void
    {
        $e = $this->makeEmployee();
        $day = Carbon::parse('2026-03-04');
        LeaveRequest::create([
            'code' => 'LR-S', 'employee_id' => $e->id, 'date_from' => $day->toDateString(),
            'date_to' => $day->toDateString(), 'type' => 'sick', 'reason' => 'x', 'status' => 'approved',
        ]);

        $s = $this->summary($e, $day, $day);

        $this->assertEquals(1.0, $s['unpaid_leave_days']);
        $this->assertEquals(1.0, $s['leave_days_by_type']['sick']);
        $this->assertEquals(0.0, $s['leave_days_by_type']['annual']);
        $this->assertEquals(0.0, $s['leave_days_by_type']['unpaid']);
        $this->assertEquals(0.0, $s['leave_days_by_type']['other']);
    }

    public function test_night_hours_for_overnight_shift(): void
    {
        $e = $this->makeEmployee();
        $day = Carbon::parse('2026-03-04');
        $shift = $this->makeShift('18:00', '02:00', 0);
        $sch = $this->schedule($e, $shift, $day);
        AttendanceLog::create([
            'employee_id' => $e->id, 'shift_schedule_id' => $sch->id, 'work_date' => $day->toDateString(),
            'check_in_at' => $day->copy()->setTime(18, 0), 'check_out_at' => $day->copy()->addDay()->setTime(2, 0),
        ]);

        $s = $this->summary($e, $day, $day);

        $this->assertEquals(8.0, $s['worked_hours']);
        $this->assertEquals(4.0, $s['night_hours']);
    }

    public function test_night_hours_zero_without_window(): void
    {
        $e = $this->makeEmployee();
        $day = Carbon::parse('2026-03-04');
        $sch = $this->schedule($e, $this->makeShift('18:00', '02:00', 0), $day);
        AttendanceLog::create([
            'employee_id' => $e->id, 'shift_schedule_id' => $sch->id, 'work_date' => $day->toDateString(),
            'check_in_at' => $day->copy()->setTime(18, 0), 'check_out_at' => $day->copy()->addDay()->setTime(2, 0),
        ]);

        $s = $this->summary($e, $day, $day, ['night_window' => null]);

        $this->assertEquals(0.0, $s['night_hours']);
    }

    public function test_holiday_applicable_days_skips_weekly_rest_day_for_office_staff(): void
    {
        $office = $this->makeEmployee();
        $wed = Carbon::parse('2026-03-04');
        $sat = Carbon::parse('2026-03-07');
        Holiday::create(['date' => $wed->toDateString(), 'name' => 'Lễ T4', 'is_paid' => true]);
        Holiday::create(['date' => $sat->toDateString(), 'name' => 'Lễ T7', 'is_paid' => true]);

        $s = $this->summary($office, $wed, $sat);
        $this->assertEquals(1, $s['holiday_applicable_days']);

        // NV vận hành chỉ nghỉ Chủ nhật → Thứ 7 vẫn là ngày lễ áp dụng.
        $ops = $this->makeEmployee(['is_office' => false]);
        $s2 = $this->summary($ops, $wed, $sat);
        $this->assertEquals(2, $s2['holiday_applicable_days']);
    }

    public function test_default_call_has_no_new_keys_and_old_values_unchanged(): void
    {
        $e = $this->makeEmployee();
        $day = Carbon::parse('2026-03-04');
        $sch = $this->schedule($e, $this->makeShift(), $day);
        AttendanceLog::create([
            'employee_id' => $e->id, 'shift_schedule_id' => $sch->id, 'work_date' => $day->toDateString(),
            'check_in_at' => $day->copy()->setTime(8, 0), 'check_out_at' => $day->copy()->setTime(17, 0),
            'overtime_hours' => 4,
        ]);
        $builder = new AttendanceTimesheetBuilder();

        $plain = $builder->build($day, $day, null, null, $e->id)['rows'][0]['summary'];
        $off   = $builder->build($day, $day, null, null, $e->id, null, ['payroll_breakdown' => false])['rows'][0]['summary'];
        $on    = $builder->build($day, $day, null, null, $e->id, null, ['payroll_breakdown' => true])['rows'][0]['summary'];

        $this->assertSame($plain, $off);
        foreach (['ot_workdays', 'ot_workdays_normal', 'ot_workdays_rest', 'ot_workdays_holiday', 'ot_hours_normal',
                  'ot_hours_rest', 'ot_hours_holiday', 'holiday_applicable_days', 'holiday_worked_hours',
                  'leave_days_by_type', 'night_hours', 'regular_hours'] as $key) {
            $this->assertArrayNotHasKey($key, $plain);
            $this->assertArrayHasKey($key, $on);
        }
        foreach ($plain as $key => $value) {
            $this->assertSame($value, $on[$key], "Khoá {$key} đổi khi bật breakdown");
        }
    }

    public function test_query_count_does_not_grow_with_employee_count_when_breakdown_enabled(): void
    {
        $day = Carbon::parse('2026-03-04');
        $shift = $this->makeShift();
        $count = function (int $n) use ($day, $shift): int {
            $ids = [];
            for ($i = 0; $i < $n; $i++) {
                $e = $this->makeEmployee();
                $ids[] = $e->id;
                $sch = $this->schedule($e, $shift, $day);
                AttendanceLog::create([
                    'employee_id' => $e->id, 'shift_schedule_id' => $sch->id, 'work_date' => $day->toDateString(),
                    'check_in_at' => $day->copy()->setTime(8, 0), 'check_out_at' => $day->copy()->setTime(17, 0),
                    'overtime_hours' => 2,
                ]);
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            (new AttendanceTimesheetBuilder())->build($day, $day, null, null, null, null, [
                'employee_ids' => $ids, 'payroll_breakdown' => true, 'night_window' => self::NIGHT,
            ]);
            $q = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $q;
        };

        $small = $count(3);
        $large = $count(30);

        $this->assertLessThanOrEqual($small + 2, $large);
    }

    public function test_paid_holiday_before_joining_or_after_resigning_is_not_counted(): void
    {
        Holiday::create(['date' => '2026-03-02', 'name' => 'Lễ đầu tháng', 'is_paid' => true]);
        Holiday::create(['date' => '2026-03-20', 'name' => 'Lễ cuối tháng', 'is_paid' => true]);
        $from = Carbon::parse('2026-03-01');
        $to = Carbon::parse('2026-03-31');

        $all = $this->makeEmployee(['joined_at' => '2025-01-01']);
        $late = $this->makeEmployee(['joined_at' => '2026-03-15']);
        $gone = $this->makeEmployee(['joined_at' => '2025-01-01', 'resigned_on' => '2026-03-10']);

        $this->assertSame(2, $this->summary($all, $from, $to)['holiday_applicable_days']);
        $this->assertSame(1, $this->summary($late, $from, $to)['holiday_applicable_days'], 'Vào ngày 15 thì không có lễ mùng 2');
        $this->assertSame(1, $this->summary($gone, $from, $to)['holiday_applicable_days'], 'Nghỉ ngày 10 thì không có lễ ngày 20');
    }

    public function test_legacy_summary_keys_are_unchanged_by_the_holiday_fix(): void
    {
        Holiday::create(['date' => '2026-03-02', 'name' => 'Lễ', 'is_paid' => true]);
        $late = $this->makeEmployee(['joined_at' => '2026-03-15']);
        $plain = (new AttendanceTimesheetBuilder())->build(Carbon::parse('2026-03-01'), Carbon::parse('2026-03-31'), null, null, $late->id)['rows']->first()['summary'];

        $this->assertArrayNotHasKey('holiday_applicable_days', $plain);
        $this->assertArrayHasKey('holiday_days', $plain);
    }
}
