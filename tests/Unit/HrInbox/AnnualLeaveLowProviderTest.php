<?php

namespace Tests\Unit\HrInbox;

use App\Models\LeaveRequest;
use App\Services\AnnualLeaveService;
use App\Services\Hr\Inbox\Providers\AnnualLeaveLowProvider;

class AnnualLeaveLowProviderTest extends InboxTestCase
{
    private function annual(int $employeeId, string $status, string $from, string $to): void
    {
        static $n = 0;
        LeaveRequest::create(['code' => 'AL'.(++$n), 'employee_id' => $employeeId, 'date_from' => $from, 'date_to' => $to, 'type' => 'annual', 'reason' => 'x', 'status' => $status]);
    }

    public function test_exhausted_and_low_leave_are_reported(): void
    {
        $out = $this->emp(['joined_at' => '2026-01-01']); // 10 tháng trọn -> 10 ngày
        $this->annual($out->id, 'approved', '2026-03-02', '2026-03-11');
        $low = $this->emp(['joined_at' => '2026-01-01']);
        $this->annual($low->id, 'approved', '2026-03-02', '2026-03-09'); // dùng 8 -> còn 2
        $fine = $this->emp(['joined_at' => '2026-01-01']);

        $tasks = $this->run_(AnnualLeaveLowProvider::class)->keyBy('employeeId');

        $this->assertCount(2, $tasks);
        $this->assertSame("annual_leave:{$out->id}:2026:exhausted", $tasks[$out->id]->key);
        $this->assertSame('action', $tasks[$out->id]->severity);
        $this->assertSame('watch', $tasks[$low->id]->severity);
        $this->assertFalse($tasks->has($fine->id));
    }

    public function test_pending_requests_and_ineligible_employees_do_not_count(): void
    {
        $pending = $this->emp(['joined_at' => '2026-01-01']);
        $this->annual($pending->id, 'pending', '2026-03-02', '2026-03-11');
        $this->emp(['employment_type' => 'part_time', 'joined_at' => '2026-01-01']);
        $this->emp(['is_office' => false, 'joined_at' => '2026-01-01']);
        $this->emp(['joined_at' => '2026-11-10']); // chưa tích luỹ ngày phép nào

        $this->assertCount(0, $this->run_(AnnualLeaveLowProvider::class));
    }

    public function test_used_days_map_matches_single_calls_in_one_query(): void
    {
        $a = $this->emp();
        $b = $this->emp();
        $this->annual($a->id, 'approved', '2026-03-02', '2026-03-04');
        $service = app(AnnualLeaveService::class);

        $map = $service->usedDaysMap([$a->id, $b->id], 2026);

        $this->assertSame($service->usedDays($a, 2026), $map[$a->id]);
        $this->assertArrayNotHasKey($b->id, $map);
        $this->assertSame([], $service->usedDaysMap([], 2026));
    }
}
