<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\ShiftSchedule;
use Illuminate\Console\Command;

/**
 * Dọn dữ liệu cũ: trước khi Employee tự huỷ ca khi chuyển sang nghỉ việc (Employee::booted()),
 * các nhân viên đã nghỉ vẫn còn ca tương lai ở trạng thái 'scheduled'. Lệnh này huỷ các ca đó
 * theo đúng quy tắc của Employee::cancelFutureShiftSchedules() (từ hôm nay trở đi, bỏ qua ca đã chấm công).
 *
 * Usage: php artisan shift-schedules:cancel-inactive --dry-run
 */
class CancelInactiveEmployeeSchedules extends Command
{
    protected $signature = 'shift-schedules:cancel-inactive
                            {--dry-run : Chỉ liệt kê, không ghi vào DB}';

    protected $description = 'Huỷ các ca tương lai của nhân viên đã nghỉ việc (is_active = false)';

    public function handle(): int
    {
        $employeeIds = ShiftSchedule::where('status', 'scheduled')
            ->where('work_date', '>=', now()->toDateString())
            ->whereDoesntHave('attendanceLog')
            ->whereHas('employee', fn($q) => $q->withTrashed()->where('is_active', false))
            ->distinct()
            ->pluck('employee_id');

        if ($employeeIds->isEmpty()) {
            $this->info('Không có ca tương lai nào của nhân viên đã nghỉ.');
            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $total = 0;
        $rows = [];

        foreach (Employee::withTrashed()->whereIn('id', $employeeIds)->orderBy('name')->get() as $employee) {
            $count = $dryRun
                ? ShiftSchedule::where('employee_id', $employee->id)
                    ->where('status', 'scheduled')
                    ->where('work_date', '>=', now()->toDateString())
                    ->whereDoesntHave('attendanceLog')
                    ->count()
                : $employee->cancelFutureShiftSchedules();

            $rows[] = [$employee->code, $employee->name, $count];
            $total += $count;
        }

        $this->table(['Mã NV', 'Tên', 'Số ca'], $rows);
        $this->info(($dryRun ? '[DRY RUN] Sẽ huỷ ' : 'Đã huỷ ') . "{$total} ca của " . count($rows) . ' nhân viên.');

        return self::SUCCESS;
    }
}
