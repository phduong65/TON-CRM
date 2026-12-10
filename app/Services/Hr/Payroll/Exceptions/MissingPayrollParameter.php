<?php

namespace App\Services\Hr\Payroll\Exceptions;

use RuntimeException;

/** Thiếu tham số theo luật: tuyệt đối KHÔNG được lặng lẽ dùng giá trị mặc định. */
class MissingPayrollParameter extends RuntimeException
{
    public function __construct(public readonly string $key, public readonly ?int $branchId, public readonly string $date)
    {
        parent::__construct("Chưa có tham số tính lương \"{$key}\" có hiệu lực tại ngày {$date}".($branchId ? " (chi nhánh #{$branchId})" : '').'.');
    }
}
