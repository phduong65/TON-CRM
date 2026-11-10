<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use App\Services\AttendanceTimesheetBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Nghỉ theo ca cụ thể: tỉ lệ ngày theo giờ công chuẩn của chính ca đó (không chia cho tổng các ca
 * trong ngày), 2 ca chồng giờ = 1 ngày làm việc, hiển thị đếm theo ngày, bảng chấm công chỉ tính
 * đúng những ngày có ca được chọn.
 */
class LeaveShiftFractionTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;
    private User $staffUser;
    private Employee $employee;
    private Shift $shiftA;
    private Shift $shiftB;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $managerRole = Role::firstOrCreate(['name' => 'manager']);
        foreach (['view-leave-requests', 'create-leave-requests', 'approve-leave-requests'] as $perm) {
            $managerRole->givePermissionTo(Permission::firstOrCreate(['name' => $perm]));
        }
        $staffRole = Role::firstOrCreate(['name' => 'staff']);
        foreach (['view-leave-requests', 'create-leave-requests'] as $perm) {
            $staffRole->givePermissionTo(Permission::firstOrCreate(['name' => $perm]));
        }

        $this->manager = User::factory()->create();
        $this->manager->assignRole('manager');
        $this->staffUser = User::factory()->create();
        $this->staffUser->assignRole('staff');

        $branch = Branch::create(['code' => 'BR-1', 'name' => 'Chi nhánh 1', 'is_active' => true]);
        $this->employee = Employee::create([
            'code' => 'EMP-01', 'name' => 'Nguyễn Tường Vy', 'user_id' => $this->staffUser->id,
            'branch_id' => $branch->id, 'is_active' => true,
            'employment_type' => 'full_time', 'is_office' => false,
        ]);

        // 2 ca chồng giờ, mỗi ca 10h = 1 công chuẩn (VD ca nhà hàng 10–20h và 11–21h).
        $this->shiftA = Shift::create([
            'code' => 'CA-1020', 'name' => 'Ca 1020', 'start_time' => '10:00', 'end_time' => '20:00',
            'break_minutes' => 0, 'work_mode' => 'onsite', 'standard_work_hours' => 10,
        ]);
        $this->shiftB = Shift::create([
            'code' => 'CA-1121', 'name' => 'Ca 1121', 'start_time' => '11:00', 'end_time' => '21:00',
            'break_minutes' => 0, 'work_mode' => 'onsite', 'standard_work_hours' => 10,
        ]);
    }

    private function schedule(Shift $shift, string $date, string $status = 'scheduled'): ShiftSchedule
    {
        return ShiftSchedule::create([
            'employee_id' => $this->employee->id, 'shift_id' => $shift->id,
            'work_date' => $date, 'status' => $status, 'assignment_type' => 'rotation',
        ]);
    }

    private function store(array $scheduleIds, string $from, string $to, string $reason = 'Nghỉ theo ca'): LeaveRequest
    {
        $response = $this->actingAs($this->staffUser)->post(route('leave-requests.store'), [
            'date_from' => $from, 'date_to' => $to, 'type' => 'unpaid', 'reason' => $reason,
            'is_partial_day' => 1, 'shift_schedule_ids' => $scheduleIds,
        ]);
        $response->assertSessionDoesntHaveErrors();

        return LeaveRequest::where('reason', $reason)->with('shiftSchedules.shift')->firstOrFail();
    }

    public function test_selecting_one_of_two_overlapping_shifts_is_a_full_day_and_takes_the_sibling_along(): void
    {
        $date = now()->addDays(3)->toDateString();
        $a = $this->schedule($this->shiftA, $date);
        $b = $this->schedule($this->shiftB, $date);

        $leave = $this->store([$b->id], $date, $date);

        $this->assertEquals(1.0, (float) $leave->day_fraction);
        $this->assertEquals(1.0, (float) $leave->shiftSchedules->firstWhere('id', $b->id)->pivot->day_fraction);
        // Ca trùng giờ còn lại được gắn kèm với tỉ lệ 0.
        $sibling = $leave->shiftSchedules->firstWhere('id', $a->id);
        $this->assertNotNull($sibling);
        $this->assertEquals(0.0, (float) $sibling->pivot->day_fraction);

        $this->actingAs($this->manager)->post(route('leave-requests.approve', $leave))->assertRedirect();

        $this->assertEquals('cancelled', $a->fresh()->status);
        $this->assertEquals('cancelled', $b->fresh()->status);
    }

    public function test_selecting_both_overlapping_shifts_is_still_one_day(): void
    {
        $date = now()->addDays(3)->toDateString();
        $a = $this->schedule($this->shiftA, $date);
        $b = $this->schedule($this->shiftB, $date);

        $leave = $this->store([$a->id, $b->id], $date, $date);

        $this->assertEquals(1.0, (float) $leave->day_fraction);
        $this->assertEquals('1 ca', $leave->daysLabel());
    }

    public function test_four_shifts_over_four_days_display_as_four_shifts_for_non_office_staff(): void
    {
        $ids   = [];
        $start = now()->addDays(3);
        for ($i = 0; $i < 4; $i++) {
            $date = $start->copy()->addDays($i)->toDateString();
            $this->schedule($this->shiftA, $date);
            $ids[] = $this->schedule($this->shiftB, $date)->id;
        }

        $leave = $this->store($ids, $start->toDateString(), $start->copy()->addDays(3)->toDateString());

        $this->assertEquals(4.0, (float) $leave->day_fraction);
        $this->assertEquals(4.0, $leave->daysCount());
        $this->assertEquals('4 ca', $leave->daysLabel());
        $this->assertEquals(
            $start->format('d/m/Y') . ' – ' . $start->copy()->addDays(3)->format('d/m/Y') . ' (4 ca)',
            $leave->periodWithDaysLabel()
        );

        $this->actingAs($this->manager)->get(route('leave-requests.index'))
            ->assertOk()
            ->assertSee('4 ca');
    }

    public function test_office_staff_still_sees_day_based_label(): void
    {
        $this->employee->update(['is_office' => true]);
        $date = now()->addDays(3)->toDateString();
        $a = $this->schedule($this->shiftA, $date);
        $this->schedule($this->shiftB, $date);

        $leave = $this->store([$a->id], $date, $date)->load('employee');

        $this->assertEquals('1 ngày · cả ngày', $leave->daysLabel());
    }

    public function test_non_overlapping_half_shift_stays_a_partial_day_and_leaves_other_shift_alone(): void
    {
        $morningShift = Shift::create([
            'code' => 'CA-S', 'name' => 'Ca sáng', 'start_time' => '08:00', 'end_time' => '12:00',
            'break_minutes' => 0, 'work_mode' => 'onsite', 'standard_work_hours' => 8,
        ]);
        $eveningShift = Shift::create([
            'code' => 'CA-T', 'name' => 'Ca tối', 'start_time' => '17:00', 'end_time' => '21:00',
            'break_minutes' => 0, 'work_mode' => 'onsite', 'standard_work_hours' => 8,
        ]);
        $date    = now()->addDays(3)->toDateString();
        $morning = $this->schedule($morningShift, $date);
        $evening = $this->schedule($eveningShift, $date);

        $leave = $this->store([$morning->id], $date, $date);

        $this->assertEquals(0.5, (float) $leave->day_fraction);
        $this->assertEquals([$morning->id], $leave->shiftSchedules->pluck('id')->all());
        $this->assertEquals('1 ca', $leave->daysLabel());

        $this->actingAs($this->manager)->post(route('leave-requests.approve', $leave));
        $this->assertEquals('scheduled', $evening->fresh()->status);
    }

    public function test_only_shift_of_the_day_shorter_than_standard_still_counts_as_a_full_day(): void
    {
        // Ca tối 6h, công chuẩn 10h → theo công chỉ 0,6, nhưng là ca duy nhất của ngày nên nghỉ trọn 1 ngày.
        $evening = Shift::create([
            'code' => 'CA-T6', 'name' => 'Ca tối 18h-00h', 'start_time' => '18:00', 'end_time' => '00:00',
            'break_minutes' => 0, 'work_mode' => 'onsite', 'standard_work_hours' => 10,
        ]);
        $date     = now()->addDays(3)->toDateString();
        $schedule = $this->schedule($evening, $date);

        $leave = $this->store([$schedule->id], $date, $date);

        $this->assertEquals(1.0, (float) $leave->day_fraction);
        $this->assertEquals('1 ca', $leave->daysLabel());
    }

    public function test_leaving_every_non_overlapping_shift_of_the_day_scales_up_to_one_day(): void
    {
        $s1 = Shift::create(['code' => 'CA-X1', 'name' => 'Ca X1', 'start_time' => '08:00', 'end_time' => '12:00', 'break_minutes' => 0, 'work_mode' => 'onsite', 'standard_work_hours' => 10]);
        $s2 = Shift::create(['code' => 'CA-X2', 'name' => 'Ca X2', 'start_time' => '17:00', 'end_time' => '21:00', 'break_minutes' => 0, 'work_mode' => 'onsite', 'standard_work_hours' => 10]);
        $date = now()->addDays(3)->toDateString();
        $a = $this->schedule($s1, $date);
        $b = $this->schedule($s2, $date);

        $leave = $this->store([$a->id, $b->id], $date, $date);

        // Theo công mỗi ca 0,4 (tổng 0,8) nhưng nghỉ hết ca trong ngày → 1 ngày, chia đều 0,5 + 0,5.
        $this->assertEquals(1.0, (float) $leave->day_fraction);
        $this->assertEquals(0.5, (float) $leave->shiftSchedules->firstWhere('id', $a->id)->pivot->day_fraction);
        $this->assertEquals(0.5, (float) $leave->shiftSchedules->firstWhere('id', $b->id)->pivot->day_fraction);
    }

    public function test_partial_leave_with_another_shift_remaining_is_counted_by_cong(): void
    {
        // Giống LR-0043: ca tối 7h (0,7 công) nghỉ, còn ca sáng 10:45–15:00 vẫn phải làm.
        $evening = Shift::create(['code' => 'CA-T7', 'name' => 'Ca tối 18h-01h', 'start_time' => '18:00', 'end_time' => '01:00', 'break_minutes' => 0, 'work_mode' => 'onsite', 'standard_work_hours' => 10]);
        $midday  = Shift::create(['code' => 'CA-G', 'name' => 'Ca giữa ngày', 'start_time' => '10:45', 'end_time' => '15:00', 'break_minutes' => 0, 'work_mode' => 'onsite', 'standard_work_hours' => 10]);
        $date = now()->addDays(3)->toDateString();
        $eve  = $this->schedule($evening, $date);
        $mid  = $this->schedule($midday, $date);

        $leave = $this->store([$eve->id], $date, $date);

        $this->assertEquals(0.7, (float) $leave->day_fraction);
        $this->assertEquals([$eve->id], $leave->shiftSchedules->pluck('id')->all());
        $this->assertEquals('1 ca', $leave->daysLabel());

        $this->actingAs($this->manager)->post(route('leave-requests.approve', $leave));
        $this->assertEquals('scheduled', $mid->fresh()->status);
    }

    public function test_short_shift_with_overlapping_sibling_is_a_full_day_and_takes_the_sibling_along(): void
    {
        $evening = Shift::create(['code' => 'CA-T6B', 'name' => 'Ca tối 18h-00h', 'start_time' => '18:00', 'end_time' => '00:00', 'break_minutes' => 0, 'work_mode' => 'onsite', 'standard_work_hours' => 10]);
        $late    = Shift::create(['code' => 'CA-T4', 'name' => 'Ca muộn 20h-00h', 'start_time' => '20:00', 'end_time' => '00:00', 'break_minutes' => 0, 'work_mode' => 'onsite', 'standard_work_hours' => 10]);
        $date = now()->addDays(3)->toDateString();
        $eve  = $this->schedule($evening, $date);
        $lat  = $this->schedule($late, $date);

        $leave = $this->store([$eve->id], $date, $date);

        $this->assertEquals(1.0, (float) $leave->day_fraction);
        $this->assertEquals(0.0, (float) $leave->shiftSchedules->firstWhere('id', $lat->id)->pivot->day_fraction);

        $this->actingAs($this->manager)->post(route('leave-requests.approve', $leave));
        $this->assertEquals('cancelled', $lat->fresh()->status);
    }

    public function test_period_label_lists_only_the_days_with_selected_shifts(): void
    {
        $start = now()->addDays(3);
        $d1 = $this->schedule($this->shiftA, $start->toDateString());
        $this->schedule($this->shiftA, $start->copy()->addDay()->toDateString());
        $d3 = $this->schedule($this->shiftA, $start->copy()->addDays(2)->toDateString());

        $leave = $this->store([$d1->id, $d3->id], $start->toDateString(), $start->copy()->addDays(2)->toDateString());

        $this->assertEquals('2 ca', $leave->daysLabel());
        $this->assertEquals(
            $start->format('d/m') . ', ' . $start->copy()->addDays(2)->format('d/m') . ' / ' . $start->format('Y'),
            $leave->periodLabel()
        );
    }

    public function test_timesheet_counts_leave_only_on_selected_days_with_per_day_fraction(): void
    {
        $start = now()->startOfDay()->addDays(3);
        $ids   = [];

        foreach ([0, 1, 3] as $offset) {
            $ids[] = $this->schedule($this->shiftB, $start->copy()->addDays($offset)->toDateString(), 'cancelled')->id;
        }
        // Ngày thứ 3 trong khoảng không chọn ca nghỉ: vẫn có ca và đi làm đủ.
        $worked = $this->schedule($this->shiftB, $start->copy()->addDays(2)->toDateString());
        AttendanceLog::create([
            'employee_id' => $this->employee->id, 'shift_schedule_id' => $worked->id,
            'work_date' => $worked->work_date->toDateString(),
            'check_in_at' => $worked->work_date->copy()->setTime(11, 0),
            'check_out_at' => $worked->work_date->copy()->setTime(21, 0),
            'check_in_method' => 'gps_ip', 'check_out_method' => 'gps_ip',
            'shift_start_time' => '11:00', 'shift_end_time' => '21:00', 'shift_break_minutes' => 0,
            'shift_type' => 'fulltime', 'shift_standard_work_hours' => 10,
            'late_minutes' => 0, 'early_minutes' => 0,
        ]);

        $leave = LeaveRequest::create([
            'code' => 'LR-TS-ML', 'employee_id' => $this->employee->id,
            'date_from' => $start->toDateString(), 'date_to' => $start->copy()->addDays(3)->toDateString(),
            'type' => 'unpaid', 'reason' => 'Nghỉ 3 ca', 'status' => 'approved',
            'is_partial_day' => true, 'day_fraction' => 3.0,
        ]);
        $leave->shiftSchedules()->attach(collect($ids)->mapWithKeys(fn($id) => [$id => ['day_fraction' => 1.0]])->all());

        $result  = (new AttendanceTimesheetBuilder())->build($start, $start->copy()->addDays(3), null, null, $this->employee->id);
        $summary = $result['rows']->first()['summary'];

        $this->assertEquals(3, $summary['unpaid_leave_days']);
        $this->assertEquals(1.0, $summary['actual_workdays']);
    }

    public function test_recalculate_command_keeps_whole_day_leave_of_a_short_only_shift_at_one(): void
    {
        $evening = Shift::create(['code' => 'CA-T6C', 'name' => 'Ca tối 18h-00h', 'start_time' => '18:00', 'end_time' => '00:00', 'break_minutes' => 0, 'work_mode' => 'onsite', 'standard_work_hours' => 10]);
        $date = now()->addDays(3)->toDateString();
        $s    = $this->schedule($evening, $date, 'cancelled');

        $leave = LeaveRequest::create([
            'code' => 'LR-OLD-02', 'employee_id' => $this->employee->id,
            'date_from' => $date, 'date_to' => $date,
            'type' => 'unpaid', 'reason' => 'Đơn cũ ca duy nhất', 'status' => 'approved',
            'is_partial_day' => true, 'day_fraction' => 1.0,
        ]);
        $leave->shiftSchedules()->attach([$s->id => ['day_fraction' => 1.0]]);

        $this->artisan('leave:recalculate-fractions', ['--apply' => true])->assertSuccessful();

        $this->assertEquals(1.0, (float) $leave->fresh()->day_fraction);
    }

    public function test_recalculate_command_reports_then_fixes_old_half_fractions(): void
    {
        $date = now()->addDays(3)->toDateString();
        $a = $this->schedule($this->shiftA, $date, 'cancelled');
        $b = $this->schedule($this->shiftB, $date, 'cancelled');

        $leave = LeaveRequest::create([
            'code' => 'LR-OLD-01', 'employee_id' => $this->employee->id,
            'date_from' => $date, 'date_to' => $date,
            'type' => 'unpaid', 'reason' => 'Đơn cũ', 'status' => 'approved',
            'is_partial_day' => true, 'day_fraction' => 0.5,
        ]);
        $leave->shiftSchedules()->attach([$b->id => ['day_fraction' => 0.5]]);

        $this->artisan('leave:recalculate-fractions')->assertSuccessful();
        $this->assertEquals(0.5, (float) $leave->fresh()->day_fraction); // chỉ báo cáo, chưa ghi

        $this->artisan('leave:recalculate-fractions', ['--apply' => true])->assertSuccessful();
        $leave = $leave->fresh()->load('shiftSchedules');
        $this->assertEquals(1.0, (float) $leave->day_fraction);
        $this->assertEquals(1.0, (float) $leave->shiftSchedules->firstWhere('id', $b->id)->pivot->day_fraction);
    }
}
