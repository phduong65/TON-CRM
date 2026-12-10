<?php

namespace Tests\Unit\Payroll;

use App\Services\Hr\Payroll\Calculation\ParamBag;
use App\Services\Hr\Payroll\Calculation\PitCalculator;
use PHPUnit\Framework\TestCase;
use Tests\Support\PayrollFixtures;

class PitCalculatorTest extends TestCase
{
    use PayrollFixtures;

    private function bag(): ParamBag
    {
        return new ParamBag($this->fakeParams(), 1, '2026-11-01');
    }

    public function test_zero_and_negative_assessable_income_gives_zero_tax(): void
    {
        $this->assertSame(0, (new PitCalculator)->progressive($this->bag(), 0, 1));
        $this->assertSame(0, (new PitCalculator)->progressive($this->bag(), -5, 1));
    }

    public function test_bracket_boundaries_are_exact(): void
    {
        $pit = new PitCalculator;

        $this->assertSame(250000, $pit->progressive($this->bag(), 5000000, 1));
        $this->assertSame(250001, $pit->progressive($this->bag(), 5000010, 1)); // 10 đồng bậc 2 = 1 đồng
        $this->assertSame(750000, $pit->progressive($this->bag(), 10000000, 1));
        $this->assertSame(1950000, $pit->progressive($this->bag(), 18000000, 1));
        $this->assertSame(4750000, $pit->progressive($this->bag(), 32000000, 1));
        $this->assertSame(9750000, $pit->progressive($this->bag(), 52000000, 1));
        $this->assertSame(18150000, $pit->progressive($this->bag(), 80000000, 1));
    }

    public function test_top_bracket_applies_above_last_limit(): void
    {
        $this->assertSame(18150000 + 7000000, (new PitCalculator)->progressive($this->bag(), 100000000, 1));
    }

    public function test_family_deduction_counts_dependents(): void
    {
        $this->assertSame(11000000 + 3 * 4400000, (new PitCalculator)->familyDeduction($this->bag(), 3));
    }

    public function test_flat_is_inclusive_of_threshold_and_skipped_with_commitment(): void
    {
        $pit = new PitCalculator;

        $this->assertSame(0, $pit->flat($this->bag(), 1999999, false, 1));
        $this->assertSame(200000, $pit->flat($this->bag(), 2000000, false, 1));
        $this->assertSame(0, $pit->flat($this->bag(), 9000000, true, 1));
    }
}
