<?php

namespace App\Services\Hr\Payroll;

use InvalidArgumentException;
use OverflowException;

/**
 * Tiền tệ dạng số nguyên đồng. Làm tròn half-up (xa số 0 với số âm) bằng số nguyên thuần,
 * không dùng float và không phụ thuộc bcmath. Vượt ngưỡng an toàn thì ném lỗi thay vì tràn lặng lẽ.
 */
final class Money
{
    /** Ngưỡng an toàn (đồng): đủ lớn cho lương tháng, đủ nhỏ để phép nhân số nguyên 64 bit không tràn. */
    public const MAX = 99_999_999_999;

    /** Số chữ số tối đa của hệ số nhân/chia sau khi bỏ dấu thập phân. */
    private const MAX_FACTOR_DIGITS = 7;

    private const MAX_SCALE = 4;

    /** Chuyển chuỗi/số thập phân sang đồng nguyên (half-up). */
    public static function fromDecimal(string|int|float $value): int
    {
        if (is_int($value)) {
            return self::guard($value);
        }
        if (is_float($value)) {
            $value = number_format($value, self::MAX_SCALE, '.', '');
        }
        [$negative, $digits, $scale] = self::parse(trim($value), false);
        $divisor = 10 ** $scale;
        if (strlen($digits) > 18 || $scale > 15) {
            throw new OverflowException('Số tiền vượt quá giới hạn cho phép.');
        }
        $number = (int) $digits;

        return self::guard(self::signed($negative, self::roundDiv($number, $divisor)));
    }

    /** Đồng nguyên -> chuỗi thập phân hai chữ số, ví dụ 1500000 -> "1500000.00". */
    public static function toDecimal(int $amount): string
    {
        self::guard($amount);
        $sign = $amount < 0 ? '-' : '';
        $abs = abs($amount);

        return $sign.$abs.'.00';
    }

    /** amount * pct / 100, với $pct là chuỗi phần trăm (vd "10.5"). */
    public static function mulRate(int $amount, string $pct): int
    {
        self::guard($amount);
        [$negativeRate, $digits, $scale] = self::parse(trim($pct), true);
        $numerator = abs($amount) * (int) $digits;
        $denominator = (10 ** $scale) * 100;
        $result = self::roundDiv($numerator, $denominator);

        return self::guard(self::signed(($amount < 0) !== $negativeRate, $result));
    }

    /** amount * num / den (vd chia lương theo ngày công), $num và $den là chuỗi số thập phân. */
    public static function prorate(int $amount, string $num, string $den): int
    {
        self::guard($amount);
        [$negNum, $numDigits, $numScale] = self::parse(trim($num), true);
        [$negDen, $denDigits, $denScale] = self::parse(trim($den), true);
        // Quy về cùng số chữ số thập phân để hai hệ số là số nguyên.
        $scale = max($numScale, $denScale);
        $numerator = (int) ($numDigits.str_repeat('0', $scale - $numScale));
        $denominator = (int) ($denDigits.str_repeat('0', $scale - $denScale));
        if ($numerator > 10 ** self::MAX_FACTOR_DIGITS || $denominator > 10 ** self::MAX_FACTOR_DIGITS) {
            throw new OverflowException('Hệ số tỷ lệ vượt quá giới hạn cho phép.');
        }
        if ($denominator === 0) {
            throw new InvalidArgumentException('Mẫu số bằng 0.');
        }
        $result = self::roundDiv(abs($amount) * $numerator, $denominator);

        return self::guard(self::signed((($amount < 0) !== $negNum) !== $negDen, $result));
    }

    /** Chia nguyên làm tròn half-up cho số không âm: (2ab + c) / 2c. */
    private static function roundDiv(int $numerator, int $denominator): int
    {
        return intdiv(2 * $numerator + $denominator, 2 * $denominator);
    }

    private static function signed(bool $negative, int $value): int
    {
        return $negative ? -$value : $value;
    }

    private static function guard(int $value): int
    {
        if (abs($value) > self::MAX) {
            throw new OverflowException('Số tiền vượt quá giới hạn cho phép.');
        }

        return $value;
    }

    /** @return array{0: bool, 1: string, 2: int} [âm?, chuỗi chữ số, số chữ số thập phân] */
    private static function parse(string $value, bool $limitDigits): array
    {
        if (! preg_match('/^([+-]?)(\d+)(?:\.(\d+))?$/', $value, $m)) {
            throw new InvalidArgumentException("Giá trị số không hợp lệ: {$value}");
        }
        $fraction = $m[3] ?? '';
        if ($limitDigits) {
            $fraction = rtrim($fraction, '0');
            if (strlen($fraction) > self::MAX_SCALE) {
                throw new InvalidArgumentException('Tối đa '.self::MAX_SCALE.' chữ số thập phân.');
            }
        }
        $digits = ltrim($m[2].$fraction, '0');
        $digits = $digits === '' ? '0' : $digits;
        if ($limitDigits && strlen($digits) > self::MAX_FACTOR_DIGITS) {
            throw new OverflowException('Hệ số vượt quá giới hạn cho phép.');
        }

        return [$m[1] === '-', $digits, strlen($fraction)];
    }
}
