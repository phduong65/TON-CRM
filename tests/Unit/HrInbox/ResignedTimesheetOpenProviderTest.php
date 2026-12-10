<?php

namespace Tests\Unit\HrInbox;

use App\Models\TimesheetConfirmation;
use App\Services\Hr\Inbox\Providers\ResignedTimesheetOpenProvider;

class ResignedTimesheetOpenProviderTest extends InboxTestCase
{
    public function test_recently_resigned_without_confirmed_timesheet_is_reported(): void
    {
        $e = $this->emp(['is_active' => false, 'resigned_on' => '2026-10-15']);

        $tasks = $this->run_(ResignedTimesheetOpenProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame("resigned_ts:{$e->id}:2026-10", $tasks[0]->key);
    }

    public function test_confirmed_old_or_active_employee_is_ignored(): void
    {
        $a = $this->emp(['is_active' => false, 'resigned_on' => '2026-10-15']);
        TimesheetConfirmation::create(['employee_id' => $a->id, 'month' => 10, 'year' => 2026, 'status' => 'confirmed']);
        $this->emp(['is_active' => false, 'resigned_on' => '2026-03-15']);
        $this->emp();

        $this->assertCount(0, $this->run_(ResignedTimesheetOpenProvider::class));
    }
}
