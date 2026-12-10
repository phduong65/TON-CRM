<?php

namespace Tests\Unit\HrInbox;

use App\Models\LeaveRequest;
use App\Services\Hr\Inbox\Providers\LeavePendingOverdueProvider;

class LeavePendingOverdueProviderTest extends InboxTestCase
{
    private function leave(int $employeeId, string $status, string $from): LeaveRequest
    {
        static $n = 0;

        return LeaveRequest::create(['code' => 'LV'.(++$n), 'employee_id' => $employeeId, 'date_from' => $from, 'date_to' => $from, 'type' => 'annual', 'reason' => 'x', 'status' => $status]);
    }

    public function test_pending_request_past_start_date_is_urgent(): void
    {
        $e = $this->emp();
        $lv = $this->leave($e->id, 'pending', '2026-11-10');

        $tasks = $this->run_(LeavePendingOverdueProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame("leave_pending:{$lv->id}", $tasks[0]->key);
        $this->assertSame('urgent', $tasks[0]->severity);
    }

    public function test_approved_or_future_requests_are_ignored(): void
    {
        $e = $this->emp();
        $this->leave($e->id, 'approved', '2026-11-10');
        $this->leave($e->id, 'pending', '2026-11-18');
        $this->leave($e->id, 'pending', '2026-12-01');

        $this->assertCount(0, $this->run_(LeavePendingOverdueProvider::class));
    }
}
