<?php

namespace App\Services\Hr\Payroll\Calculation;

/** Kết quả tính một dòng lương. Tiền là số nguyên đồng; ngày/giờ là chuỗi thập phân 2 chữ số. */
final class PayrollResult
{
    /** @param array<string, int|string|bool|null|array> $v */
    public function __construct(private readonly array $v) {}

    public function __get(string $name): mixed
    {
        return $this->v[$name] ?? null;
    }

    public function __isset(string $name): bool
    {
        return isset($this->v[$name]);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->v;
    }

    /** @return array<int, array<string, mixed>> */
    public function items(): array
    {
        return $this->v['items'];
    }
}
