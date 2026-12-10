<?php

namespace Tests\Unit\HrInbox;

use App\Models\Team;
use App\Services\Hr\Inbox\Providers\TeamOverQuotaProvider;

class TeamOverQuotaProviderTest extends InboxTestCase
{
    public function test_team_over_quota_is_reported_per_month(): void
    {
        $this->team->update(['headcount_quota' => 1]);
        $this->emp();
        $this->emp();

        $tasks = $this->run_(TeamOverQuotaProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame("over_quota:{$this->team->id}:2026-11", $tasks[0]->key);
        $this->assertSame('action', $tasks[0]->severity);
    }

    public function test_within_quota_or_no_quota_is_not_reported(): void
    {
        $this->team->update(['headcount_quota' => 2]);
        $this->emp();
        $this->emp();
        $other = Team::create(['branch_id' => $this->branch->id, 'name' => 'T2', 'code' => 'T2', 'is_active' => true, 'headcount_quota' => 0]);
        $this->emp(['team_id' => $other->id]);

        $this->assertCount(0, $this->run_(TeamOverQuotaProvider::class));
    }
}
