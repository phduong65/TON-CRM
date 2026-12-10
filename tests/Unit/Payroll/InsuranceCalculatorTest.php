<?php

namespace Tests\Unit\Payroll;

use App\Services\Hr\Payroll\Calculation\Fraction;
use App\Services\Hr\Payroll\Calculation\InsuranceCalculator;
use App\Services\Hr\Payroll\Calculation\ParamBag;
use App\Services\Hr\Payroll\Exceptions\MissingPayrollParameter;
use PHPUnit\Framework\TestCase;
use Tests\Support\PayrollFixtures;

class InsuranceCalculatorTest extends TestCase
{
    use PayrollFixtures;

    private function bag(array $o = []): ParamBag
    {
        return new ParamBag($this->fakeParams($o), 1, '2026-11-01');
    }

    private function run_(int $insured, string $leave = '0', ?string $region = 'I', array $o = []): array
    {
        return (new InsuranceCalculator)->calculate($this->bag($o), true, $insured, $region, Fraction::parse($leave), 1);
    }

    public function test_below_caps_uses_insured_salary(): void
    {
        $r = $this->run_(10000000);

        $this->assertSame(1050000, $r['employee']);
        $this->assertSame(2150000, $r['employer']);
        $this->assertSame(200000, $r['union_fund']);
    }

    public function test_social_and_health_base_is_capped_by_reference_salary_multiple(): void
    {
        $r = $this->run_(60000000);

        $this->assertSame(46800000, $r['breakdown']['social_base']);
        $this->assertSame(5046000, $r['employee']);
    }

    public function test_unemployment_base_is_capped_by_regional_minimum_wage(): void
    {
        $r = $this->run_(200000000, '0', 'II');

        $this->assertSame(4410000 * 20, $r['breakdown']['unemployment_base']);
    }

    public function test_long_unpaid_leave_skips_both_sides_but_not_for_shorter_leave(): void
    {
        $skip = $this->run_(10000000, '14');
        $keep = $this->run_(10000000, '13.99');

        $this->assertSame([0, 0, 'unpaid_leave'], [$skip['employee'], $skip['employer'], $skip['skip_reason']]);
        $this->assertSame(1050000, $keep['employee']);
    }

    public function test_zero_threshold_disables_the_skip_rule(): void
    {
        $r = $this->run_(10000000, '30', 'I', ['insurance.unpaid_leave_skip_days' => 0]);

        $this->assertNull($r['skip_reason']);
    }

    public function test_not_insured_has_nothing(): void
    {
        $r = (new InsuranceCalculator)->calculate($this->bag(), false, 10000000, 'I', Fraction::zero(), 1);

        $this->assertSame([0, 0, 0, 'not_insured'], [$r['employee'], $r['employer'], $r['union_fund'], $r['skip_reason']]);
    }

    public function test_missing_region_value_or_parameter_throws(): void
    {
        $this->expectException(MissingPayrollParameter::class);
        $this->run_(10000000, '0', 'IV', ['region.minimum_wage' => ['I' => 1]]);
    }

    public function test_rounding_unit_rounds_each_fund_once(): void
    {
        $r = (new InsuranceCalculator)->calculate($this->bag(), true, 10001234, 'I', Fraction::zero(), 1000);

        $this->assertSame(0, $r['employee'] % 1000);
        $this->assertSame(0, $r['employer'] % 1000);
    }

    public function test_union_fund_uses_the_capped_social_base(): void
    {
        $r = $this->run_(60000000);

        $this->assertSame(46800000, $r['breakdown']['social_base']);
        $this->assertSame(936000, $r['union_fund']); // 2% của 46.800.000, không phải 2% của 60.000.000
    }

    public function test_union_fund_is_capped_even_when_insurance_is_skipped_for_long_leave(): void
    {
        $r = $this->run_(60000000, '14');

        $this->assertSame(936000, $r['union_fund']);
        $this->assertSame(0, $r['employee']);
    }
}
