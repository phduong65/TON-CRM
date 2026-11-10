<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Services\AttendanceRankService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceRankServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_points_accumulate_across_months_and_late_days_deduct_ten_once(): void
    {
        $employee = Employee::create(['code' => 'RANK-DEMO', 'name' => 'Nhân viên rank', 'is_active' => true]);

        $this->checkIn($employee->id, '2026-10-31', 0);
        $this->checkIn($employee->id, '2026-11-01', 0);
        $this->checkIn($employee->id, '2026-11-02', 12);
        $this->checkIn($employee->id, '2026-11-02', 0);
        $this->checkIn($employee->id, '2026-11-03', 0);
        $this->checkIn($employee->id, '2026-11-04', 0, 'holiday');
        $this->checkIn($employee->id, '2026-11-12', 0);

        $points = app(AttendanceRankService::class)->pointsForEmployee($employee->id, Carbon::parse('2026-11-10'));

        $this->assertSame(20, $points);
    }

    public function test_late_check_in_cannot_make_balance_negative(): void
    {
        $employee = Employee::create(['code' => 'RANK-ZERO', 'name' => 'Nhân viên mới', 'is_active' => true]);
        $this->checkIn($employee->id, '2026-11-01', 10);
        $this->checkIn($employee->id, '2026-11-02', 0);

        $points = app(AttendanceRankService::class)->pointsForEmployee($employee->id, Carbon::parse('2026-11-10'));

        $this->assertSame(10, $points);
    }

    private function checkIn(int $employeeId, string $date, int $lateMinutes, ?string $source = null): void
    {
        AttendanceLog::create([
            'employee_id' => $employeeId,
            'work_date' => $date,
            'check_in_at' => $date . ' 09:00:00',
            'late_minutes' => $lateMinutes,
            'check_in_method' => 'wfh',
            'source' => $source,
        ]);
    }
}
