<?php

namespace Tests\Unit\HrInbox;

use App\Models\EmployeeProfile;
use App\Services\Hr\Inbox\Providers\BirthdayProvider;

class BirthdayProviderTest extends InboxTestCase
{
    public function test_birthday_in_current_month_is_watch(): void
    {
        $e = $this->emp();
        EmployeeProfile::create(['employee_id' => $e->id, 'date_of_birth' => '1995-11-25']);

        $tasks = $this->run_(BirthdayProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame("birthday:{$e->id}:2026", $tasks[0]->key);
        $this->assertSame('watch', $tasks[0]->severity);
        $this->assertSame('2026-11-25', $tasks[0]->dueDate->toDateString());
    }

    public function test_other_month_or_inactive_is_ignored(): void
    {
        EmployeeProfile::create(['employee_id' => $this->emp()->id, 'date_of_birth' => '1995-12-01']);
        EmployeeProfile::create(['employee_id' => $this->emp(['is_active' => false])->id, 'date_of_birth' => '1995-11-05']);

        $this->assertCount(0, $this->run_(BirthdayProvider::class));
    }
}
