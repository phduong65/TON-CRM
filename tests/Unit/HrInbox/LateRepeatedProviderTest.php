<?php

namespace Tests\Unit\HrInbox;

use App\Models\AttendanceLog;
use App\Services\Hr\Inbox\Providers\LateRepeatedProvider;

class LateRepeatedProviderTest extends InboxTestCase
{
    private function late(int $employeeId, string $date, int $minutes): void
    {
        AttendanceLog::create(['employee_id' => $employeeId, 'work_date' => $date, 'late_minutes' => $minutes]);
    }

    public function test_three_late_days_this_month_is_reported(): void
    {
        $e = $this->emp();
        foreach (['2026-11-02', '2026-11-03', '2026-11-04'] as $d) {
            $this->late($e->id, $d, 5);
        }

        $tasks = $this->run_(LateRepeatedProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame("late:{$e->id}:2026-11", $tasks[0]->key);
    }

    public function test_last_month_on_time_or_below_count_is_ignored(): void
    {
        $a = $this->emp();
        foreach (['2026-10-02', '2026-10-03', '2026-10-04'] as $d) {
            $this->late($a->id, $d, 5);
        }
        $b = $this->emp();
        $this->late($b->id, '2026-11-02', 5);
        $this->late($b->id, '2026-11-03', 5);
        $this->late($b->id, '2026-11-04', 0);

        $this->assertCount(0, $this->run_(LateRepeatedProvider::class));
        $this->assertCount(1, $this->run_(LateRepeatedProvider::class, ['count' => 2]));
    }
}
