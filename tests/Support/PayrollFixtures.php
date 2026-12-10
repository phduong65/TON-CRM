<?php

namespace Tests\Support;

use App\Services\Hr\Payroll\Calculation\PayrollInput;

/**
 * Tham số GIẢ LẬP cho test tính lương: KHÔNG phải số pháp lý, chỉ để kiểm thử công thức.
 * (Công thức của app đọc mọi số qua PayrollParameterResolver; test dựng sẵn bộ số này.)
 */
trait PayrollFixtures
{
    /** @return array<string, mixed> */
    protected function fakeParams(array $override = []): array
    {
        return array_replace([
            'payroll.rounding_unit' => 1,
            'ot.rate_normal' => '150', 'ot.rate_rest' => '200', 'ot.rate_holiday' => '300',
            'night.premium_rate' => '30', 'night.window' => ['from' => '22:00', 'to' => '06:00'],
            'insurance.employee_rates' => ['retirement' => '8', 'health' => '1.5', 'unemployment' => '1'],
            'insurance.employer_rates' => ['sickness_maternity' => '3', 'retirement' => '14', 'occupational' => '0.5', 'health' => '3', 'unemployment' => '1'],
            'insurance.union_fund_rate' => '2',
            'insurance.reference_salary' => 2340000, 'insurance.cap_multiplier' => 20, 'insurance.bhtn_cap_multiplier' => 20,
            'insurance.unpaid_leave_skip_days' => 14,
            'region.minimum_wage' => ['I' => 4960000, 'II' => 4410000, 'III' => 3860000, 'IV' => 3450000],
            'pit.personal_deduction' => 11000000, 'pit.dependent_deduction' => 4400000,
            'pit.brackets' => [
                ['to' => 5000000, 'rate' => '5'], ['to' => 10000000, 'rate' => '10'], ['to' => 18000000, 'rate' => '15'],
                ['to' => 32000000, 'rate' => '20'], ['to' => 52000000, 'rate' => '25'], ['to' => 80000000, 'rate' => '30'], ['to' => null, 'rate' => '35'],
            ],
            'pit.flat_rate' => '10', 'pit.flat_threshold' => 2000000, 'pit.exempt_ot_premium' => true,
        ], $override);
    }

    protected function zeroAttendance(array $override = []): array
    {
        $a = array_fill_keys(PayrollInput::ATTENDANCE_KEYS, '0.00');

        return array_replace($a, $override);
    }

    /** @param array<string, mixed> $o khoá theo PayrollInput::toArray() */
    protected function makeInput(array $o = []): PayrollInput
    {
        $defaults = [
            'branch_id' => 1, 'period_start' => '2026-11-01', 'pay_basis' => 'monthly', 'base_salary' => 10000000, 'hourly_rate' => 0,
            'performance_salary' => 0, 'insured_salary' => 10000000, 'is_insured' => true, 'pit_method' => 'progressive', 'has_commitment_08' => false,
            'dependents_count' => 0, 'wage_region' => 'I', 'standard_days' => '26', 'standard_hours' => '8', 'employment_days' => 30, 'calendar_days' => 30,
            'night_premium_enabled' => false, 'kpi_pct' => '100', 'attendance' => $this->zeroAttendance(), 'items' => [], 'params' => $this->fakeParams(),
        ];
        if (isset($o['attendance'])) {
            $o['attendance'] = $this->zeroAttendance($o['attendance']);
        }

        return PayrollInput::fromArray(array_replace($defaults, $o));
    }

    /** Khoản phụ cấp mẫu (cấu hình như danh mục khoản lương). */
    protected function item(string $code, array $o = []): array
    {
        return $o + ['code' => $code, 'name' => $code, 'group' => 'allowance', 'calc_type' => 'fixed_monthly', 'day_basis' => 'worked', 'amount' => 0,
            'is_taxable' => true, 'tax_exempt_cap' => null, 'counts_for_insurance' => false, 'prorate_partial_month' => true];
    }
}
