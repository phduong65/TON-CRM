<?php

namespace App\Listeners;

use App\Events\PayrollPeriodReopened;
use App\Services\Hr\Insurance\InsuranceListService;

/** Mở lại kỳ lương thì bỏ danh sách đóng BHXH của tháng đó (chốt lại sẽ dựng lại). */
class ForgetInsuranceLines
{
    public function __construct(private readonly InsuranceListService $service) {}

    public function handle(PayrollPeriodReopened $event): void
    {
        try {
            $this->service->forget($event->period);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
