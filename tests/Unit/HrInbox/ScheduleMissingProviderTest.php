<?php

namespace Tests\Unit\HrInbox;

use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\Team;
use App\Services\Hr\Inbox\Providers\ScheduleMissingProvider;
use Carbon\Carbon;

class ScheduleMissingProviderTest extends InboxTestCase
{
    private Team $floor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->floor = Team::create(['branch_id' => $this->branch->id, 'name' => 'Floor', 'code' => 'FL', 'is_active' => true, 'is_office' => false]);
    }

    public function test_reports_team_without_schedule_when_next_monday_is_near(): void
    {
        Carbon::setTestNow('2026-11-21 09:00:00'); // Thứ Bảy, thứ Hai = 11-23
        $this->emp(['team_id' => $this->floor->id, 'is_office' => false]);

        $tasks = $this->run_(ScheduleMissingProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame("schedule_missing:{$this->floor->id}:2026-11-23", $tasks[0]->key);
    }

    public function test_not_reported_when_far_scheduled_or_office_team(): void
    {
        $e = $this->emp(['team_id' => $this->floor->id, 'is_office' => false]);
        $this->emp(); // team văn phòng
        // Thứ Tư: còn 5 ngày tới thứ Hai > 3
        $this->assertCount(0, $this->run_(ScheduleMissingProvider::class));

        Carbon::setTestNow('2026-11-21 09:00:00');
        $shift = Shift::create(['code' => 'S1', 'name' => 'Ca', 'start_time' => '08:00', 'end_time' => '17:00', 'work_mode' => 'onsite', 'is_active' => true]);
        ShiftSchedule::create(['employee_id' => $e->id, 'shift_id' => $shift->id, 'work_date' => '2026-11-24', 'status' => 'scheduled']);

        $this->assertCount(0, $this->run_(ScheduleMissingProvider::class));
    }
}
