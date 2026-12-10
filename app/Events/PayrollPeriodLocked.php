<?php

namespace App\Events;

use App\Models\PayrollPeriod;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** Phát sau khi kỳ lương được chốt (đã commit). Các bước sau (bảng chi lương, BHXH) lắng nghe sự kiện này. */
class PayrollPeriodLocked
{
    use Dispatchable;

    public function __construct(public readonly PayrollPeriod $period, public readonly User $actor) {}
}
