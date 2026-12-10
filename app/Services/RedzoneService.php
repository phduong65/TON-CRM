<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeScore;
use App\Models\MonthlyEmployeeScore;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Nguồn duy nhất cho "ai đang ở Redzone" — dùng chung cho trang Redzone, badge sidebar/menu và dashboard.
 * Quy tắc giống RedzoneController: chỉ nhân viên đang làm việc (is_active), điểm THÁNG = điểm mặc định
 * − điểm trừ đã duyệt trong tháng, Redzone = điểm tháng rơi vào vùng 'red' (MonthlyEmployeeScore::computeZone).
 */
class RedzoneService
{
    /**
     * @return Collection<int, int> employee_id => điểm tháng, chỉ những nhân viên đang làm việc ở Redzone
     */
    public function redzoneScores(?int $month = null, ?int $year = null): Collection
    {
        $month ??= now()->month;
        $year ??= now()->year;
        $defaultScore = (int) Setting::getValue('default_score_per_month', 100);

        $deductions = EmployeeScore::where('type', 'penalty')
            ->where('points', '<', 0)
            ->whereMonth('created_at', $month)
            ->whereYear('created_at', $year)
            ->groupBy('employee_id')
            ->selectRaw('employee_id, SUM(ABS(points)) as total_deducted')
            ->pluck('total_deducted', 'employee_id')
            ->map(fn($v) => (int) $v);

        $thresholds = [
            (int) Setting::getValue('greenzone_min', 90),
            (int) Setting::getValue('yellowzone_min', 80),
            (int) Setting::getValue('orangezone_min', 70),
        ];

        $employeeIds = Employee::where('is_active', true)->pluck('id');

        return $employeeIds
            ->mapWithKeys(fn($id) => [$id => max(0, $defaultScore - $deductions->get($id, 0))])
            ->filter(fn($score) => MonthlyEmployeeScore::computeZone($score, $thresholds) === 'red');
    }

    public function redzoneCount(?int $month = null, ?int $year = null): int
    {
        return $this->redzoneScores($month, $year)->count();
    }
}
