<?php

namespace App\Events;

use App\Models\PayrollPeriod;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** Phát sau khi kỳ lương được mở lại (đã commit). */
class PayrollPeriodReopened
{
    use Dispatchable;

    public function __construct(public readonly PayrollPeriod $period, public readonly User $actor, public readonly string $reason) {}
}
