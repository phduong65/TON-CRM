<?php

namespace Tests\Unit;

use App\Models\HrRecurringTask;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class RecurringTaskScheduleTest extends TestCase
{
    private function task(int $day, bool $shift = true): HrRecurringTask
    {
        return new HrRecurringTask(['day_of_month' => $day, 'shift_weekend' => $shift]);
    }

    public function test_day_31_is_clamped_to_end_of_february(): void
    {
        $this->assertSame('2027-02-28', $this->task(31, false)->dueDateFor(CarbonImmutable::parse('2027-02-10'))->toDateString());
        $this->assertSame('2028-02-29', $this->task(31, false)->dueDateFor(CarbonImmutable::parse('2028-02-10'))->toDateString());
    }

    public function test_weekend_moves_to_monday_only_when_enabled(): void
    {
        // 2026-11-21 Thứ Bảy, 2026-11-22 Chủ nhật
        $month = CarbonImmutable::parse('2026-11-05');
        $this->assertSame('2026-11-23', $this->task(21)->dueDateFor($month)->toDateString());
        $this->assertSame('2026-11-23', $this->task(22)->dueDateFor($month)->toDateString());
        $this->assertSame('2026-11-21', $this->task(21, false)->dueDateFor($month)->toDateString());
        $this->assertSame('2026-11-20', $this->task(20)->dueDateFor($month)->toDateString());
    }
}
