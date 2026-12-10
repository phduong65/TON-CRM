<?php

namespace App\Services\Hr\Payroll\Calculation;

use InvalidArgumentException;
use OverflowException;

/**
 * Phân số số nguyên (tử/mẫu) dùng cho tính lương: giữ chính xác đến lúc làm tròn một lần ở cuối,
 * không dùng float và không phụ thuộc bcmath. Mọi phép nhân đều rút gọn trước và ném OverflowException
 * thay vì tràn số nguyên lặng lẽ.
 */
final class Fraction
{
    private const MAX_SCALE = 8;

    private function __construct(public readonly int $n, public readonly int $d) {}

    public static function of(int $n, int $d = 1): self
    {
        if ($d === 0) {
            throw new InvalidArgumentException('Mẫu số bằng 0.');
        }
        if ($d < 0) {
            $n = -$n;
            $d = -$d;
        }
        $g = self::gcd(abs($n), $d);

        return new self(intdiv($n, $g), intdiv($d, $g));
    }

    public static function zero(): self
    {
        return new self(0, 1);
    }

    /** Chuỗi/số thập phân ("26", "1.5", "-0.25") -> phân số chính xác. */
    public static function parse(string|int|float|null $value): self
    {
        if ($value === null || $value === '') {
            return self::zero();
        }
        if (is_int($value)) {
            return new self($value, 1);
        }
        if (is_float($value)) {
            $value = rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
            $value = $value === '' || $value === '-' ? '0' : $value;
        }
        if (! preg_match('/^([+-]?)(\d+)(?:\.(\d+))?$/', trim((string) $value), $m)) {
            throw new InvalidArgumentException("Giá trị số không hợp lệ: {$value}");
        }
        $fraction = rtrim($m[3] ?? '', '0');
        if (strlen($fraction) > self::MAX_SCALE || strlen($m[2]) + strlen($fraction) > 17) {
            throw new OverflowException('Giá trị số vượt quá giới hạn cho phép.');
        }
        $n = (int) ($m[2].$fraction);

        return self::of($m[1] === '-' ? -$n : $n, 10 ** strlen($fraction));
    }

    public function add(self $o): self
    {
        $g = self::gcd($this->d, $o->d);
        $left = self::mul64($this->n, intdiv($o->d, $g));
        $right = self::mul64($o->n, intdiv($this->d, $g));
        $sum = $left + $right;
        if (is_float($sum)) {
            throw new OverflowException('Số vượt quá giới hạn tính toán.');
        }

        return self::of($sum, self::mul64($this->d, intdiv($o->d, $g)));
    }

    public function sub(self $o): self
    {
        return $this->add(new self(-$o->n, $o->d));
    }

    public function mul(self|int $o): self
    {
        $o = is_int($o) ? new self($o, 1) : $o;
        $g1 = self::gcd(abs($this->n), $o->d);
        $g2 = self::gcd(abs($o->n), $this->d);

        return new self(
            self::mul64(intdiv($this->n, $g1 ?: 1), intdiv($o->n, $g2 ?: 1)),
            self::mul64(intdiv($this->d, $g2 ?: 1), intdiv($o->d, $g1 ?: 1)),
        );
    }

    public function div(self|int $o): self
    {
        $o = is_int($o) ? new self($o, 1) : $o;
        if ($o->n === 0) {
            throw new InvalidArgumentException('Chia cho 0.');
        }

        return $this->mul(self::of($o->d, $o->n));
    }

    public function isZero(): bool
    {
        return $this->n === 0;
    }

    public function isPositive(): bool
    {
        return $this->n > 0;
    }

    public function compare(self $o): int
    {
        return $this->sub($o)->n <=> 0;
    }

    public function max(self $o): self
    {
        return $this->compare($o) >= 0 ? $this : $o;
    }

    public function min(self $o): self
    {
        return $this->compare($o) <= 0 ? $this : $o;
    }

    /** Làm tròn half-up (xa số 0) về bội số của $unit rồi trả số nguyên. Một lần duy nhất ở cuối phép tính. */
    public function roundTo(int $unit = 1): int
    {
        if ($unit < 1) {
            throw new InvalidArgumentException('Đơn vị làm tròn phải >= 1.');
        }
        $den = self::mul64($this->d, $unit);
        $abs = abs($this->n);
        $twice = self::mul64($abs, 2);
        $sum = $twice + $den;
        if (is_float($sum)) {
            throw new OverflowException('Số vượt quá giới hạn tính toán.');
        }
        $units = intdiv($sum, self::mul64($den, 2));
        $value = self::mul64($units, $unit);

        return $this->n < 0 ? -$value : $value;
    }

    /** Chuỗi thập phân cố định $scale chữ số (half-up). */
    public function toFixed(int $scale = 2): string
    {
        $scaled = $this->mul(10 ** $scale)->roundTo(1);
        $sign = $scaled < 0 ? '-' : '';
        $digits = str_pad((string) abs($scaled), $scale + 1, '0', STR_PAD_LEFT);

        return $sign.substr($digits, 0, strlen($digits) - $scale).($scale > 0 ? '.'.substr($digits, -$scale) : '');
    }

    private static function mul64(int $a, int $b): int
    {
        $r = $a * $b;
        if (is_float($r)) {
            throw new OverflowException('Số vượt quá giới hạn tính toán.');
        }

        return $r;
    }

    private static function gcd(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }

        return $a === 0 ? 1 : $a;
    }
}
