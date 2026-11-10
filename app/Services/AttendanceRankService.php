<?php

namespace App\Services;

use App\Models\AttendanceLog;
use Carbon\Carbon;

class AttendanceRankService
{
    public function pointsForEmployee(int $employeeId, ?Carbon $asOf = null): int
    {
        $asOf ??= Carbon::now('Asia/Ho_Chi_Minh');

        $days = AttendanceLog::query()
            ->where('employee_id', $employeeId)
            ->where('work_date', '<=', $asOf->toDateString())
            ->whereNotNull('check_in_at')
            ->whereNull('holiday_id')
            ->where(fn ($query) => $query->whereNull('source')->orWhere('source', '!=', 'holiday'))
            ->select('work_date')
            ->selectRaw('MAX(CASE WHEN late_minutes > 0 THEN 1 ELSE 0 END) AS has_late')
            ->groupBy('work_date')
            ->orderBy('work_date')
            ->get();

        return $days->reduce(
            fn (int $points, AttendanceLog $day) => max(0, $points + ($day->has_late ? -10 : 10)),
            0
        );
    }
}
