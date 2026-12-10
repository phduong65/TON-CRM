<?php

namespace App\Services\Hr\Payroll;

use Illuminate\Support\Facades\DB;

/** Đọc riêng dữ liệu minh họa, không thêm kỳ lương vào cơ sở vận hành. */
class PayrollDashboardDemoService
{
    public function available(): bool
    {
        return app()->environment('local') && is_file(base_path('scratch/glass-demo/hr-dashboard-demo.sqlite'));
    }

    public function summary(): array
    {
        abort_unless($this->available(), 404);
        config(['database.connections.hr_dashboard_demo' => [
            'driver' => 'sqlite', 'database' => base_path('scratch/glass-demo/hr-dashboard-demo.sqlite'),
            'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        $periods = DB::connection('hr_dashboard_demo')->table('payroll_periods')
            ->whereIn('status', ['locked', 'approved', 'paid'])->orderByDesc('period_start')->limit(3)->get();
        $months = $periods->reverse()->values()->map(function ($period) {
            $totals = json_decode($period->totals ?? '{}', true) ?: [];
            $date = \Carbon\CarbonImmutable::parse($period->period_start);

            return [
                'month' => $date->format('Y-m'), 'label' => $date->format('m/Y'),
                'headcount' => (int) ($totals['headcount'] ?? 0), 'total_cost' => (int) ($totals['total_cost'] ?? 0),
                'gross' => (int) ($totals['gross'] ?? 0), 'net' => (int) ($totals['net'] ?? 0),
                'deductions' => (int) ($totals['insurance_employee'] ?? 0) + (int) ($totals['pit'] ?? 0) + (int) ($totals['deductions_after_tax'] ?? 0),
                'structure' => [
                    'salary' => (int) ($totals['base_pay'] ?? 0) + (int) ($totals['ot_pay'] ?? 0) + (int) ($totals['night_pay'] ?? 0),
                    'allowance' => (int) ($totals['allowance_total'] ?? 0),
                    'kpi_bonus' => (int) ($totals['kpi'] ?? 0) + (int) ($totals['bonus'] ?? 0),
                    'employer' => (int) ($totals['insurance_employer'] ?? 0) + (int) ($totals['union_fund'] ?? 0),
                ],
            ];
        })->all();

        return ['months' => $months, 'has_unverified' => false];
    }
}
