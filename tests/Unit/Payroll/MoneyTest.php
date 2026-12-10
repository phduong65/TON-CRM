<?php

namespace Tests\Unit\Payroll;

use App\Services\Hr\Payroll\Money;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_prorate_matches_reference_example(): void
    {
        $this->assertSame(9230769, Money::prorate(10000000, '24', '26'));
    }

    public function test_prorate_rounds_half_up(): void
    {
        $this->assertSame(1, Money::prorate(1, '1', '2'));   // 0.5 -> 1
        $this->assertSame(0, Money::prorate(1, '1', '3'));   // 0.33 -> 0
        $this->assertSame(2, Money::prorate(3, '1', '2'));   // 1.5 -> 2
        $this->assertSame(2, Money::prorate(5, '1', '3'));   // 1.67 -> 2
    }

    public function test_prorate_accepts_decimal_days(): void
    {
        $this->assertSame(8653846, Money::prorate(10000000, '22.5', '26'));
        $this->assertSame(10000000, Money::prorate(10000000, '26.0', '26'));
    }

    public function test_mul_rate_half_up(): void
    {
        $this->assertSame(10500, Money::mulRate(100000, '10.5'));
    }

    public function test_mul_rate_half_up_is_inclusive(): void
    {
        $this->assertSame(3, Money::mulRate(25, '10')); // 2.5 -> 3
        $this->assertSame(2, Money::mulRate(24, '10')); // 2.4 -> 2
        $this->assertSame(0, Money::mulRate(4, '10'));  // 0.4 -> 0
        $this->assertSame(1, Money::mulRate(5, '10'));  // 0.5 -> 1
    }

    public function test_negative_amounts_round_half_away_from_zero(): void
    {
        $this->assertSame(-3, Money::mulRate(-25, '10'));
        $this->assertSame(-1, Money::prorate(-1, '1', '2'));
    }

    public function test_from_decimal_and_to_decimal(): void
    {
        $this->assertSame(1235, Money::fromDecimal('1234.50'));
        $this->assertSame(1234, Money::fromDecimal('1234.49'));
        $this->assertSame(1500000, Money::fromDecimal('1500000.00'));
        $this->assertSame(-1235, Money::fromDecimal('-1234.5'));
        $this->assertSame(42, Money::fromDecimal(42));
        $this->assertSame('1500000.00', Money::toDecimal(1500000));
        $this->assertSame('-20.00', Money::toDecimal(-20));
    }

    public function test_overflow_throws_instead_of_wrapping(): void
    {
        $this->expectException(OverflowException::class);
        Money::fromDecimal('100000000000');
    }

    public function test_amount_above_limit_is_rejected_in_every_operation(): void
    {
        foreach ([fn () => Money::mulRate(Money::MAX + 1, '10'), fn () => Money::prorate(Money::MAX + 1, '1', '2'), fn () => Money::toDecimal(Money::MAX + 1)] as $call) {
            try {
                $call();
                $this->fail('Phải ném OverflowException');
            } catch (OverflowException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_result_overflow_is_detected(): void
    {
        $this->expectException(OverflowException::class);
        Money::mulRate(Money::MAX, '500'); // 5 lần mức trần
    }

    public function test_max_amount_does_not_wrap_around_in_intermediate_math(): void
    {
        $this->assertSame(Money::MAX, Money::mulRate(Money::MAX, '100'));
        $this->assertSame(Money::MAX, Money::prorate(Money::MAX, '26', '26'));
    }

    public function test_oversized_factor_is_rejected(): void
    {
        $this->expectException(OverflowException::class);
        Money::prorate(1000, '123456789', '26');
    }

    public function test_invalid_input_and_zero_denominator(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::prorate(1000, '1', '0');
    }

    public function test_non_numeric_input_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::mulRate(1000, 'abc');
    }
}
