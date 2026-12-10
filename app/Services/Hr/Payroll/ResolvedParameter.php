<?php

namespace App\Services\Hr\Payroll;

/** Kết quả tra cứu một tham số: giá trị + phiên bản đã dùng + trạng thái xác nhận. */
final class ResolvedParameter
{
    public function __construct(
        public readonly string $key,
        public readonly mixed $value,
        public readonly int $versionId,
        public readonly bool $verified,
        public readonly string $effectiveFrom,
        public readonly ?int $branchId,
        public readonly string $legalBasis = '',
    ) {}
}
