<?php

namespace App\Services\Hr\Payroll\Calculation;

use App\Services\Hr\Payroll\Exceptions\MissingPayrollParameter;
use App\Services\Hr\Payroll\Money;

/**
 * Túi tham số theo luật của một lần tính. Chỉ đọc từ dữ liệu đã nạp sẵn (không truy cập DB), thiếu khoá thì
 * ném MissingPayrollParameter: tuyệt đối không dùng giá trị mặc định.
 */
final class ParamBag
{
    /** @var array<string, true> */
    private array $used = [];

    /** @param array<string, mixed> $values khoá => giá trị đã giải mã */
    public function __construct(private readonly array $values, private readonly ?int $branchId, private readonly string $date) {}

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values) && $this->values[$key] !== null;
    }

    public function get(string $key): mixed
    {
        if (! $this->has($key)) {
            throw new MissingPayrollParameter($key, $this->branchId, $this->date);
        }
        $this->used[$key] = true;

        return $this->values[$key];
    }

    public function money(string $key): int
    {
        return Money::fromDecimal((string) $this->get($key));
    }

    public function int(string $key): int
    {
        return (int) $this->get($key);
    }

    public function bool(string $key): bool
    {
        return filter_var($this->get($key), FILTER_VALIDATE_BOOLEAN);
    }

    /** Tỷ lệ phần trăm -> phân số của 1 (vd "10.5" -> 21/200). */
    public function rate(string $key): Fraction
    {
        return Fraction::parse((string) $this->get($key))->div(100);
    }

    /** Phần tử của tham số dạng bản đồ; thiếu phần tử cũng coi là thiếu tham số. */
    public function mapItem(string $key, string $item): mixed
    {
        $map = $this->get($key);
        if (! is_array($map) || ! array_key_exists($item, $map) || $map[$item] === null) {
            throw new MissingPayrollParameter($key.'['.$item.']', $this->branchId, $this->date);
        }

        return $map[$item];
    }

    /** @return array<int, string> các khoá đã đọc */
    public function usedKeys(): array
    {
        return array_keys($this->used);
    }
}
