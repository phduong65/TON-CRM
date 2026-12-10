<?php

namespace App\Services\Hr\Payroll;

use App\Models\PayrollBranchSetting;
use App\Models\PayrollPeriod;
use App\Models\ShiftSchedule;
use App\Services\AttendanceTimesheetBuilder;
use Carbon\Carbon;

/**
 * Lấy dữ liệu chấm công cho kỳ lương từ AttendanceTimesheetBuilder (nguồn duy nhất của bảng công), 1 lần cho cả danh sách nhân viên.
 * Số công chuẩn theo cài đặt chi nhánh: builder (theo bảng công) | fixed (số cố định) | schedule (theo lịch xếp ca).
 */
class PayrollAttendanceSource
{
    public function __construct(private readonly AttendanceTimesheetBuilder $builder, private readonly PayrollParameterResolver $resolver) {}

    /**
     * @param  array<int, int>  $employeeIds
     * @return array<int, AttendanceSummary> khoá theo employee_id
     */
    public function forPeriod(PayrollPeriod $period, array $employeeIds): array
    {
        $employeeIds = array_values(array_unique(array_map('intval', $employeeIds)));
        if ($employeeIds === []) {
            return [];
        }
        $setting = PayrollBranchSetting::forBranch((int) $period->branch_id);
        $from = Carbon::parse($period->period_start->toDateString())->startOfDay();
        $to = Carbon::parse($period->period_end->toDateString())->startOfDay();

        $options = ['employee_ids' => $employeeIds, 'payroll_breakdown' => true];
        if ($setting->night_premium_enabled) {
            $window = $this->resolver->resolve('night.window', (int) $period->branch_id, $from)->value;
            $options['night_window'] = ['from' => (string) ($window['from'] ?? ''), 'to' => (string) ($window['to'] ?? '')];
        }
        $rows = $this->builder->build($from, $to, null, null, null, null, $options)['rows'];

        $scheduleDays = $setting->standard_days_mode === 'schedule' ? $this->scheduledDays($employeeIds, $from, $to) : [];

        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row['employee']->id;
            $out[$id] = $this->summarize($row['summary'], $setting, $scheduleDays[$id] ?? 0);
        }

        return $out;
    }

    /** @param array<string, mixed> $s */
    private function summarize(array $s, PayrollBranchSetting $setting, int $scheduleDays): AttendanceSummary
    {
        $n = fn ($v): string => number_format((float) $v, 2, '.', '');
        $values = [
            'actual_workdays' => $n($s['actual_workdays'] ?? 0), 'holiday_workdays' => $n($s['holiday_workdays'] ?? 0),
            'ot_workdays_normal' => $n($s['ot_workdays_normal'] ?? 0), 'ot_workdays_rest' => $n($s['ot_workdays_rest'] ?? 0),
            'ot_workdays_holiday' => $n($s['ot_workdays_holiday'] ?? 0), 'paid_leave_days' => $n(max(0, (float) ($s['paid_leave_days'] ?? 0) - (float) ($s['paid_leave_on_holiday'] ?? 0))),
            'holiday_applicable_days' => $n($s['holiday_applicable_days'] ?? 0), 'unpaid_leave_days' => $n(max(0, (float) ($s['unpaid_leave_days'] ?? 0) - (float) ($s['unpaid_leave_on_holiday'] ?? 0))),
            'leave_sick' => $n($s['leave_days_by_type']['sick'] ?? 0), 'ot_hours_normal' => $n($s['ot_hours_normal'] ?? 0),
            'ot_hours_rest' => $n($s['ot_hours_rest'] ?? 0), 'ot_hours_holiday' => $n($s['ot_hours_holiday'] ?? 0),
            'holiday_worked_hours' => $n($s['holiday_worked_hours'] ?? 0), 'night_hours' => $n($s['night_hours'] ?? 0), 'worked_hours' => $n($s['worked_hours'] ?? 0),
        ];

        $assumed = false;
        $standard = (string) (int) ($s['standard_workdays'] ?? 0);
        if ($setting->standard_days_mode === 'fixed' && $setting->standard_days_fixed !== null) {
            $standard = $n($setting->standard_days_fixed);
        } elseif ($setting->standard_days_mode === 'schedule') {
            if ($scheduleDays > 0) {
                $standard = (string) $scheduleDays;
            } else {
                $assumed = true; // chưa xếp ca nào: tạm lấy công chuẩn theo bảng công
            }
        }

        return new AttendanceSummary($values, $standard, $assumed, Money::fromDecimal($n($s['holiday_bonus_amount'] ?? 0)));
    }

    /** @return array<int, int> employee_id => số ngày có ca xếp trong kỳ */
    private function scheduledDays(array $employeeIds, Carbon $from, Carbon $to): array
    {
        return ShiftSchedule::query()->whereIn('employee_id', $employeeIds)
            ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])->where('status', 'scheduled')
            ->selectRaw('employee_id, COUNT(DISTINCT work_date) as days')->groupBy('employee_id')->pluck('days', 'employee_id')
            ->map(fn ($v) => (int) $v)->all();
    }
}
