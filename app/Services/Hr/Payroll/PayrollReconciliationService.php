<?php

namespace App\Services\Hr\Payroll;

use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PayrollBranchSetting;
use App\Models\PayrollPeriod;
use App\Models\TimesheetConfirmation;
use Illuminate\Support\Collection;

/**
 * Đối chiếu bảng lương với chấm công hiện tại. Dựng lại bảng công lúc mở trang, KHÔNG lưu và KHÔNG tính lại lương.
 */
class PayrollReconciliationService
{
    public function __construct(private readonly PayrollAttendanceSource $source) {}

    /**
     * @return array{rows: array<int, array<string, string>>, counts: array<string, int>, changed_after_lock: bool}
     */
    public function compare(PayrollPeriod $period): array
    {
        $lines = $period->lines()->get(['id', 'employee_id', 'employee_code', 'employee_name', 'paid_days', 'ot_hours_normal', 'ot_hours_rest', 'ot_hours_holiday', 'has_manual']);
        $threshold = (float) PayrollBranchSetting::forBranch((int) $period->branch_id)->attendance_mismatch_threshold_days;
        $start = $period->period_start->toDateString();
        $end = $period->period_end->toDateString();

        $withLogs = AttendanceLog::query()->whereBetween('work_date', [$start, $end])
            ->whereIn('employee_id', Employee::withTrashed()->where('branch_id', $period->branch_id)->select('id'))
            ->distinct()->pluck('employee_id');
        $extraIds = $withLogs->diff($lines->pluck('employee_id'))->values();
        $ids = $lines->pluck('employee_id')->merge($extraIds)->all();
        $live = $this->source->forPeriod($period, $ids);
        $extraEmployees = $extraIds->isEmpty() ? collect() : Employee::withTrashed()->whereIn('id', $extraIds)->get(['id', 'code', 'name'])->keyBy('id');

        $rows = [];
        foreach ($lines as $line) {
            $s = ($live[(int) $line->employee_id] ?? AttendanceSummary::empty())->toInputArray();
            $worked = (float) $s['actual_workdays'] + (float) $s['holiday_workdays'] + (float) $s['paid_leave_days'] + (float) $s['holiday_applicable_days'];
            if ($worked <= 0 && ! $this->hasLogs($withLogs, $line->employee_id)) {
                $rows[] = $this->row('line_without_attendance', $line->employee_code, $line->employee_name, 'Có dòng lương nhưng không có công trong tháng.');

                continue;
            }
            $paid = (float) $s['actual_workdays'] - (float) $s['ot_workdays_normal'] - (float) $s['ot_workdays_rest'] + (float) $s['paid_leave_days'] + (float) $s['holiday_applicable_days'];
            $diffDays = round($paid - (float) $line->paid_days, 2);
            if (abs($diffDays) >= $threshold && $threshold > 0) {
                $rows[] = $this->row('paid_days_mismatch', $line->employee_code, $line->employee_name,
                    'Ngày hưởng lương trên bảng lương '.$line->paid_days.', chấm công hiện tại '.number_format($paid, 2, '.', '').'.');
            }
            $otLine = (float) $line->ot_hours_normal + (float) $line->ot_hours_rest + (float) $line->ot_hours_holiday;
            $otLive = (float) $s['ot_hours_normal'] + (float) $s['ot_hours_rest'] + (float) $s['ot_hours_holiday'];
            if ($threshold > 0 && abs($otLive - $otLine) >= $threshold) {
                $rows[] = $this->row('ot_hours_mismatch', $line->employee_code, $line->employee_name,
                    'Giờ tăng ca trên bảng lương '.number_format($otLine, 2, '.', '').', chấm công hiện tại '.number_format($otLive, 2, '.', '').'.');
            }
        }
        foreach ($extraIds as $id) {
            $e = $extraEmployees->get($id);
            $rows[] = $this->row('attendance_without_line', $e?->code, $e?->name, 'Có chấm công trong tháng nhưng không có dòng lương.');
        }

        $unconfirmed = $this->unconfirmed($period, $lines);
        foreach ($unconfirmed as $line) {
            $rows[] = $this->row('timesheet_unconfirmed', $line->employee_code, $line->employee_name, 'Bảng công chưa được xác nhận.');
        }

        $counts = [];
        foreach ($rows as $r) {
            $counts[$r['type']] = ($counts[$r['type']] ?? 0) + 1;
        }

        return ['rows' => $rows, 'counts' => $counts, 'changed_after_lock' => $this->changedAfterLock($period, $lines->pluck('employee_id'))];
    }

    /** Kỳ đã chốt: có dữ liệu chấm công, nghỉ phép, xác nhận công của các nhân viên trong tháng được cập nhật sau lúc chốt không. */
    public function changedAfterLock(PayrollPeriod $period, Collection $employeeIds): bool
    {
        if ($period->locked_at === null || $employeeIds->isEmpty()) {
            return false;
        }
        $start = $period->period_start->toDateString();
        $end = $period->period_end->toDateString();
        $lockedAt = $period->locked_at;

        $log = AttendanceLog::query()->whereIn('employee_id', $employeeIds)->whereBetween('work_date', [$start, $end])->max('updated_at');
        $leave = LeaveRequest::query()->whereIn('employee_id', $employeeIds)->where('date_from', '<=', $end)->where('date_to', '>=', $start)->max('updated_at');
        $conf = TimesheetConfirmation::query()->whereIn('employee_id', $employeeIds)->where('month', (int) $period->period_start->format('n'))
            ->where('year', (int) $period->period_start->format('Y'))->max('updated_at');

        foreach ([$log, $leave, $conf] as $latest) {
            if ($latest !== null && \Illuminate\Support\Carbon::parse($latest)->gt($lockedAt)) {
                return true;
            }
        }

        return false;
    }

    private function unconfirmed(PayrollPeriod $period, Collection $lines): Collection
    {
        $confirmed = TimesheetConfirmation::query()->whereIn('employee_id', $lines->pluck('employee_id'))
            ->where('month', (int) $period->period_start->format('n'))->where('year', (int) $period->period_start->format('Y'))
            ->where('status', 'confirmed')->pluck('employee_id');

        return $lines->whereNotIn('employee_id', $confirmed);
    }

    private function hasLogs(Collection $withLogs, int $employeeId): bool
    {
        return $withLogs->contains($employeeId);
    }

    /** @return array<string, string> */
    private function row(string $type, ?string $code, ?string $name, string $detail): array
    {
        return ['type' => $type, 'code' => (string) $code, 'name' => (string) $name, 'detail' => $detail];
    }

    public static function typeLabel(string $type): string
    {
        return match ($type) {
            'paid_days_mismatch' => 'Lệch ngày công', 'ot_hours_mismatch' => 'Lệch giờ tăng ca', 'attendance_without_line' => 'Có công, không có dòng lương',
            'line_without_attendance' => 'Có dòng lương, không có công', 'timesheet_unconfirmed' => 'Bảng công chưa xác nhận', default => $type,
        };
    }
}
