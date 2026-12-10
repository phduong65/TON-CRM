<?php

namespace App\Listeners;

use App\Events\PayrollPeriodLocked;
use App\Services\Hr\Insurance\InsuranceListService;

/**
 * Chốt kỳ lương thì dựng danh sách đóng BHXH. Kỳ đã chốt xong (đã commit) trước khi sự kiện phát, nên lỗi ở đây KHÔNG được làm hỏng việc chốt:
 * ghi log, và chạy lại bằng `php artisan insurance:materialize`.
 */
class MaterializeInsuranceLines
{
    public function __construct(private readonly InsuranceListService $service) {}

    public function handle(PayrollPeriodLocked $event): void
    {
        try {
            $this->service->materialize($event->period);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
