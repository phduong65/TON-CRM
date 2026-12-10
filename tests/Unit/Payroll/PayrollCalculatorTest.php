<?php

namespace Tests\Unit\Payroll;

use App\Services\Hr\Payroll\Calculation\PayrollCalculator;
use App\Services\Hr\Payroll\Exceptions\MissingPayrollParameter;
use PHPUnit\Framework\TestCase;
use Tests\Support\PayrollFixtures;

/** Các ví dụ số kiểm từng đồng. Tham số là số GIẢ LẬP dựng trong PayrollFixtures, không phải số pháp lý. */
class PayrollCalculatorTest extends TestCase
{
    use PayrollFixtures;

    private function calc(array $o = [])
    {
        return (new PayrollCalculator)->calculate($this->makeInput($o));
    }

    /** VD1: lương 10 triệu, P=24 (W=22, PL=1, H=1), tăng ca thường 4h, ăn ca miễn thuế có trần, 1 phụ thuộc, tạm ứng 1 triệu. */
    private function example1(array $override = []): array
    {
        return array_replace([
            'base_salary' => 10000000, 'insured_salary' => 11000000, 'dependents_count' => 1,
            'attendance' => ['actual_workdays' => '22.50', 'ot_workdays_normal' => '0.50', 'ot_hours_normal' => '4.00', 'paid_leave_days' => '1.00', 'holiday_applicable_days' => '1'],
            'items' => [
                $this->item('meal', ['calc_type' => 'per_workday', 'amount' => 30000, 'is_taxable' => false, 'tax_exempt_cap' => 730000]),
                $this->item('phone', ['amount' => 500000]),
                $this->item('position', ['amount' => 1000000, 'counts_for_insurance' => true]),
                $this->item('advance', ['group' => 'deduction', 'calc_type' => 'manual_monthly', 'amount' => 1000000, 'is_taxable' => false]),
            ],
        ], $override);
    }

    public function test_example_1_matches_every_dong(): void
    {
        $r = $this->calc($this->example1());

        $this->assertSame('24.00', $r->paid_days);
        $this->assertSame('22.00', $r->worked_days);
        $this->assertSame(9230769, $r->base_pay);
        $this->assertSame(288462, $r->ot_pay);
        $this->assertSame(660000, $r->exempt_allowance);
        $this->assertSame(2160000, $r->allowance_total);
        $this->assertSame(11679231, $r->gross);
        $this->assertSame(756154, $r->exempt_income); // 660.000 ăn ca + 96.154 phụ trội tăng ca
        $this->assertSame(1155000, $r->insurance_employee);
        $this->assertSame(10923077, $r->taxable_income);
        $this->assertSame(15400000, $r->family_deduction);
        $this->assertSame(0, $r->assessable_income);
        $this->assertSame(0, $r->pit);
        $this->assertSame(1000000, $r->deductions_after_tax);
        $this->assertSame(9524231, $r->net);
        $this->assertSame(2365000, $r->insurance_employer);
        $this->assertSame(220000, $r->union_fund);
        $this->assertSame(14264231, $r->total_cost);
    }

    public function test_example_1_ot_premium_is_96154(): void
    {
        $r = $this->calc($this->example1());

        $this->assertSame(96154, $r->exempt_income - $r->exempt_allowance);
    }

    public function test_example_2_progressive_tax(): void
    {
        $r = $this->calc([
            'base_salary' => 30000000, 'insured_salary' => 30000000,
            'attendance' => ['actual_workdays' => '26.00'],
            'items' => [
                $this->item('phone', ['amount' => 500000]),
                $this->item('meal', ['calc_type' => 'per_workday', 'amount' => 30000, 'is_taxable' => false, 'tax_exempt_cap' => 730000]),
            ],
        ]);

        $this->assertSame('26.00', $r->paid_days);
        $this->assertSame(31280000, $r->gross);
        $this->assertSame(730000, $r->exempt_allowance);
        $this->assertSame(3150000, $r->insurance_employee);
        $this->assertSame(30550000, $r->taxable_income);
        $this->assertSame(16400000, $r->assessable_income);
        $this->assertSame(1710000, $r->pit); // 250.000 + 500.000 + 960.000
        $this->assertSame(26420000, $r->net);
        $this->assertSame(6450000, $r->insurance_employer);
        $this->assertSame(600000, $r->union_fund);
        $this->assertSame(38330000, $r->total_cost);
    }

    public function test_example_3_caps_social_insurance_and_unemployment_base(): void
    {
        $r = $this->calc(['base_salary' => 60000000, 'insured_salary' => 60000000, 'attendance' => ['actual_workdays' => '26.00']]);

        $b = $r->insurance_breakdown;
        $this->assertSame(46800000, $b['social_base']);
        $this->assertSame(60000000, $b['unemployment_base']);
        $this->assertSame(3744000, $b['employee']['retirement']);
        $this->assertSame(702000, $b['employee']['health']);
        $this->assertSame(600000, $b['employee']['unemployment']);
        $this->assertSame(5046000, $r->insurance_employee);
    }

    public function test_unemployment_base_is_capped_by_regional_minimum_wage(): void
    {
        $params = $this->fakeParams(['region.minimum_wage' => ['I' => 2000000, 'II' => 2000000, 'III' => 2000000, 'IV' => 2000000]]);

        $r = $this->calc(['base_salary' => 60000000, 'insured_salary' => 60000000, 'attendance' => ['actual_workdays' => '26.00'], 'params' => $params]);

        $this->assertSame(40000000, $r->insurance_breakdown['unemployment_base']);
        $this->assertSame(400000, $r->insurance_breakdown['employee']['unemployment']);
    }

    public function test_example_4_flat_withholding_for_collaborators(): void
    {
        $over = ['pit_method' => 'flat', 'is_insured' => false, 'attendance' => ['actual_workdays' => '26.00']];

        $this->assertSame(500000, $this->calc($over + ['base_salary' => 5000000, 'insured_salary' => 0])->pit);
        $this->assertSame(0, $this->calc($over + ['base_salary' => 1500000, 'insured_salary' => 0])->pit, 'Dưới ngưỡng thì không khấu trừ');
        $this->assertSame(0, $this->calc($over + ['base_salary' => 5000000, 'insured_salary' => 0, 'has_commitment_08' => true])->pit, 'Có cam kết thì không khấu trừ');
    }

    public function test_flat_threshold_is_inclusive(): void
    {
        $r = $this->calc(['pit_method' => 'flat', 'is_insured' => false, 'base_salary' => 2000000, 'insured_salary' => 0, 'attendance' => ['actual_workdays' => '26.00']]);

        $this->assertSame(200000, $r->pit);
    }

    public function test_example_5_attendance_bonus_requires_threshold(): void
    {
        $bonus = $this->item('attendance_bonus', ['calc_type' => 'full_if_threshold', 'amount' => 500000, 'attendance_threshold_pct' => '100']);

        $short = $this->calc(['attendance' => ['actual_workdays' => '25.00'], 'items' => [$bonus]]);
        $full = $this->calc(['attendance' => ['actual_workdays' => '26.00'], 'items' => [$bonus]]);

        $this->assertSame(0, $short->allowance_total);
        $this->assertSame(500000, $full->allowance_total);
    }

    public function test_example_6_long_unpaid_leave_skips_insurance_both_sides(): void
    {
        $r = $this->calc(['attendance' => ['actual_workdays' => '10.00', 'unpaid_leave_days' => '14.00']]);

        $this->assertSame(0, $r->insurance_employee);
        $this->assertSame(0, $r->insurance_employer);
        $this->assertSame('unpaid_leave', $r->insurance_skip_reason);
    }

    public function test_unpaid_leave_below_threshold_keeps_insurance(): void
    {
        $r = $this->calc(['attendance' => ['actual_workdays' => '20.00', 'unpaid_leave_days' => '13.00']]);

        $this->assertNull($r->insurance_skip_reason);
        $this->assertSame(1050000, $r->insurance_employee);
    }

    public function test_sick_leave_counts_toward_skip_threshold_but_not_unpaid_days_column(): void
    {
        $r = $this->calc(['attendance' => ['actual_workdays' => '10.00', 'unpaid_leave_days' => '14.00', 'leave_sick' => '4.00']]);

        $this->assertSame('10.00', $r->unpaid_leave_days);
        $this->assertSame('4.00', $r->insurance_leave_days);
        $this->assertSame('unpaid_leave', $r->insurance_skip_reason);
    }

    public function test_example_7_negative_net_raises_blocking_warning(): void
    {
        $r = $this->calc(['base_salary' => 1000000, 'insured_salary' => 0, 'attendance' => ['actual_workdays' => '26.00'],
            'items' => [$this->item('advance', ['group' => 'deduction', 'calc_type' => 'manual_monthly', 'amount' => 5000000, 'is_taxable' => false])]]);

        $this->assertLessThan(0, $r->net);
        $this->assertContains('net_negative', $r->warnings);
    }

    public function test_not_insured_has_no_insurance_or_union_fund(): void
    {
        $r = $this->calc(['is_insured' => false, 'attendance' => ['actual_workdays' => '26.00']]);

        $this->assertSame(0, $r->insurance_employee + $r->insurance_employer + $r->union_fund);
        $this->assertSame('not_insured', $r->insurance_skip_reason);
    }

    public function test_calc_types(): void
    {
        $att = ['attendance' => ['actual_workdays' => '20.00', 'paid_leave_days' => '2.00', 'holiday_applicable_days' => '2', 'holiday_workdays' => '1.00']];
        // W=20, HW=1, PL=2, H=2 => P=24, S=26
        $items = [
            $this->item('fixed', ['calc_type' => 'fixed_monthly', 'amount' => 260000]),
            $this->item('worked', ['calc_type' => 'per_workday', 'day_basis' => 'worked', 'amount' => 10000]),
            $this->item('paid', ['calc_type' => 'per_workday', 'day_basis' => 'paid', 'amount' => 10000]),
            $this->item('prorated', ['calc_type' => 'prorated', 'amount' => 260000]),
            $this->item('pct', ['calc_type' => 'pct_insured_salary', 'rate' => '5', 'amount' => 0]),
            $this->item('manual', ['calc_type' => 'manual_monthly', 'amount' => 123000]),
        ];

        $r = $this->calc($att + ['items' => $items]);
        $by = collect($r->items())->keyBy('code');

        $this->assertSame(260000, $by['fixed']['amount']);
        $this->assertSame(210000, $by['worked']['amount']); // (20 + 1) ngày
        $this->assertSame(240000, $by['paid']['amount']);
        $this->assertSame(240000, $by['prorated']['amount']);
        $this->assertSame(500000, $by['pct']['amount']); // 5% của 10.000.000
        $this->assertSame(123000, $by['manual']['amount']);
    }

    public function test_tax_exempt_cap_splits_taxable_remainder(): void
    {
        $r = $this->calc(['attendance' => ['actual_workdays' => '26.00'], 'items' => [
            $this->item('meal', ['amount' => 900000, 'is_taxable' => false, 'tax_exempt_cap' => 730000]),
            $this->item('uncapped', ['amount' => 100000, 'is_taxable' => false]),
        ]]);

        $this->assertSame(830000, $r->exempt_allowance);
        $this->assertSame(170000, $r->taxable_allowance);
    }

    public function test_partial_month_uses_employment_ratio_for_fixed_allowances(): void
    {
        $item = $this->item('phone', ['amount' => 300000]);

        $half = $this->calc(['employment_days' => 15, 'calendar_days' => 30, 'attendance' => ['actual_workdays' => '13.00'], 'items' => [$item]]);
        $noProrate = $this->calc(['employment_days' => 15, 'calendar_days' => 30, 'attendance' => ['actual_workdays' => '13.00'],
            'items' => [$this->item('phone', ['amount' => 300000, 'prorate_partial_month' => false])]]);

        $this->assertSame(150000, $half->allowance_total);
        $this->assertSame(300000, $noProrate->allowance_total);
        $this->assertSame(5000000, $half->base_pay);
    }

    public function test_hourly_pay_basis_uses_rate_times_worked_hours(): void
    {
        $r = $this->calc(['pay_basis' => 'hourly', 'base_salary' => 0, 'hourly_rate' => 30000, 'insured_salary' => 0, 'is_insured' => false,
            'attendance' => ['worked_hours' => '100.50', 'ot_hours_normal' => '2.00']]);

        $this->assertSame(3015000, $r->base_pay);
        $this->assertSame(90000, $r->ot_pay); // 30.000 x 2 x 150%
    }

    public function test_holiday_work_pays_holiday_day_and_holiday_rate_hours(): void
    {
        // Ngày lễ có lương (H=1) và có đi làm 8 giờ: lương ngày lễ nằm trong P, giờ làm tính theo hệ số lễ.
        $r = $this->calc(['attendance' => ['actual_workdays' => '21.00', 'holiday_workdays' => '1.00', 'holiday_applicable_days' => '1', 'holiday_worked_hours' => '8.00']]);

        $this->assertSame('22.00', $r->paid_days);
        $this->assertSame(8461538, $r->base_pay);
        $this->assertSame(1153846, $r->ot_pay); // 10.000.000 / 26 / 8 x 8 x 300%
    }

    public function test_overtime_workdays_are_not_paid_twice(): void
    {
        $r = $this->calc(['attendance' => ['actual_workdays' => '1.50', 'ot_workdays_rest' => '0.50', 'ot_workdays_normal' => '0.50', 'ot_hours_normal' => '4.00', 'ot_hours_rest' => '4.00']]);

        $this->assertSame('0.50', $r->worked_days);
    }

    public function test_night_premium_only_when_enabled(): void
    {
        $att = ['attendance' => ['actual_workdays' => '26.00', 'night_hours' => '10.00']];

        $off = $this->calc($att);
        $on = $this->calc($att + ['night_premium_enabled' => true]);

        $this->assertSame(0, $off->night_pay);
        $this->assertSame(144231, $on->night_pay); // 10.000.000 / 26 / 8 x 10 x 30%
        $this->assertSame(144231, $on->exempt_income);
    }

    public function test_rounding_unit_is_applied_once(): void
    {
        $r = $this->calc(['params' => $this->fakeParams(['payroll.rounding_unit' => 1000]), 'attendance' => ['actual_workdays' => '24.00']]);

        $this->assertSame(9231000, $r->base_pay);
    }

    public function test_missing_parameter_throws_instead_of_defaulting(): void
    {
        $params = $this->fakeParams();
        unset($params['pit.brackets']);

        $this->expectException(MissingPayrollParameter::class);
        $this->expectExceptionMessage('pit.brackets');
        $this->calc(['params' => $params, 'base_salary' => 30000000, 'insured_salary' => 30000000, 'attendance' => ['actual_workdays' => '26.00']]);
    }

    public function test_missing_overtime_rate_is_only_required_when_overtime_exists(): void
    {
        $params = $this->fakeParams();
        unset($params['ot.rate_normal']);

        $this->assertSame(0, $this->calc(['params' => $params, 'attendance' => ['actual_workdays' => '26.00']])->ot_pay);
        $this->expectException(MissingPayrollParameter::class);
        $this->calc(['params' => $params, 'attendance' => ['actual_workdays' => '26.00', 'ot_hours_normal' => '2.00']]);
    }

    public function test_same_input_gives_same_result(): void
    {
        $a = $this->calc($this->example1())->toArray();
        $b = $this->calc($this->example1())->toArray();

        $this->assertSame($a, $b);
    }

    public function test_overrides_replace_computed_days(): void
    {
        $r = $this->calc(['attendance' => ['actual_workdays' => '20.00', 'override_paid_days' => '26.00']]);

        $this->assertSame(10000000, $r->base_pay);
        $this->assertSame('26.00', $r->paid_days);
    }

    public function test_kpi_is_performance_salary_times_percentage_then_prorated(): void
    {
        $kpi = $this->item('kpi', ['group' => 'kpi', 'calc_type' => 'prorated', 'amount' => 2000000, 'is_kpi_base' => true]);

        $r = $this->calc(['kpi_pct' => '80', 'attendance' => ['actual_workdays' => '13.00'], 'items' => [$kpi]]);

        $this->assertSame(800000, $r->kpi); // 2.000.000 x 80% x 13 / 26
        $this->assertSame(800000, $r->taxable_income - $r->base_pay);
    }

    public function test_ot_premium_exempt_is_rounded_once_with_rounding_unit(): void
    {
        $params = $this->fakeParams(['payroll.rounding_unit' => 1000]);

        $r = $this->calc(['params' => $params, 'attendance' => ['actual_workdays' => '26.00', 'ot_hours_normal' => '4.00']]);

        // 10.000.000 / 26 / 8 x (4 x 150% - 4) = 96.153,8 -> 96.000 (một lần làm tròn), không phải 288.000 - 192.000 = 96.000 qua hai lần
        $this->assertSame(96000, $r->exempt_income);
        $this->assertSame(288000, $r->ot_pay);
    }

    public function test_zero_employment_days_gives_zero_for_partial_month_allowances(): void
    {
        $r = $this->calc(['employment_days' => 0, 'calendar_days' => 30, 'attendance' => ['actual_workdays' => '0.00'], 'items' => [$this->item('phone', ['amount' => 300000])]]);

        $this->assertSame(0, $r->allowance_total);
    }
}
