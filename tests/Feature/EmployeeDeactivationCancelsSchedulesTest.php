<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeDeactivationCancelsSchedulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_deactivating_employee_cancels_future_schedules_only(): void
    {
        // Arrange
        $branch = Branch::create(['code' => 'BR-1', 'name' => 'Chi nhánh 1', 'is_active' => true]);
        $employee = Employee::create([
            'code' => 'EMP-01', 'name' => 'Nguyễn Văn A', 'branch_id' => $branch->id, 'is_active' => true,
        ]);
        $shift = Shift::create([
            'code' => 'CA-1', 'name' => 'Ca 1', 'start_time' => '08:00', 'end_time' => '17:00', 'work_mode' => 'onsite',
        ]);
        $make = fn($date) => ShiftSchedule::create([
            'employee_id' => $employee->id, 'shift_id' => $shift->id, 'branch_id' => $branch->id,
            'work_date' => $date, 'assignment_type' => 'rotation', 'status' => 'scheduled',
        ]);
        $past       = $make(now()->subDay()->toDateString());
        $todayDone  = $make(now()->toDateString());
        $future     = $make(now()->addDays(3)->toDateString());
        AttendanceLog::create([
            'employee_id' => $employee->id, 'shift_schedule_id' => $todayDone->id,
            'work_date' => now()->toDateString(), 'check_in_at' => now(),
        ]);

        // Act
        $employee->update(['is_active' => false]);

        // Assert
        $this->assertSame('scheduled', $past->fresh()->status);
        $this->assertSame('scheduled', $todayDone->fresh()->status);
        $this->assertSame('cancelled', $future->fresh()->status);
    }

    public function test_command_cancels_leftover_schedules_of_inactive_employees(): void
    {
        // Arrange — dữ liệu cũ: nhân viên đã nghỉ nhưng còn ca tương lai (tạo trực tiếp, không qua sự kiện model)
        $branch = Branch::create(['code' => 'BR-1', 'name' => 'Chi nhánh 1', 'is_active' => true]);
        $inactive = Employee::create(['code' => 'EMP-01', 'name' => 'A', 'branch_id' => $branch->id, 'is_active' => false]);
        $active   = Employee::create(['code' => 'EMP-02', 'name' => 'B', 'branch_id' => $branch->id, 'is_active' => true]);
        $shift = Shift::create([
            'code' => 'CA-1', 'name' => 'Ca 1', 'start_time' => '08:00', 'end_time' => '17:00', 'work_mode' => 'onsite',
        ]);
        $make = fn($emp) => ShiftSchedule::create([
            'employee_id' => $emp->id, 'shift_id' => $shift->id, 'branch_id' => $branch->id,
            'work_date' => now()->addDays(2)->toDateString(), 'assignment_type' => 'rotation', 'status' => 'scheduled',
        ]);
        $inactiveSchedule = $make($inactive);
        $activeSchedule   = $make($active);

        // Dry run không ghi gì
        $this->artisan('shift-schedules:cancel-inactive --dry-run')->assertSuccessful();
        $this->assertSame('scheduled', $inactiveSchedule->fresh()->status);

        // Act
        $this->artisan('shift-schedules:cancel-inactive')->assertSuccessful();

        // Assert
        $this->assertSame('cancelled', $inactiveSchedule->fresh()->status);
        $this->assertSame('scheduled', $activeSchedule->fresh()->status);
    }
}
