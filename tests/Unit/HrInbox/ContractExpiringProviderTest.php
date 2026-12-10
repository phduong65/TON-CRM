<?php

namespace Tests\Unit\HrInbox;

use App\Services\Hr\Inbox\Providers\ContractExpiringProvider;

class ContractExpiringProviderTest extends InboxTestCase
{
    public function test_expiring_contract_is_reported_with_severity(): void
    {
        $a = $this->emp();
        $this->contract($a, ['ends_on' => '2026-11-25']);   // 7 ngày -> urgent
        $b = $this->emp();
        $this->contract($b, ['ends_on' => '2026-12-10']);   // 22 ngày -> action

        $tasks = $this->run_(ContractExpiringProvider::class)->keyBy('employeeId');

        $this->assertCount(2, $tasks);
        $this->assertSame('urgent', $tasks[$a->id]->severity);
        $this->assertSame('action', $tasks[$b->id]->severity);
        $this->assertStringEndsWith(':2026-11-25', $tasks[$a->id]->key);
    }

    public function test_renewed_contract_is_not_reported(): void
    {
        $e = $this->emp();
        $this->contract($e, ['ends_on' => '2026-12-05']);
        $this->contract($e, ['starts_on' => '2026-12-06', 'ends_on' => '2027-12-05']);

        $this->assertCount(0, $this->run_(ContractExpiringProvider::class));
    }

    public function test_terminated_far_or_inactive_contracts_are_ignored(): void
    {
        $this->contract($this->emp(), ['ends_on' => '2026-12-05', 'terminated_on' => '2026-11-01']);
        $this->contract($this->emp(), ['ends_on' => '2027-06-01']);
        $this->contract($this->emp(['is_active' => false]), ['ends_on' => '2026-12-05']);

        $this->assertCount(0, $this->run_(ContractExpiringProvider::class));
    }

    public function test_days_param_override_changes_window(): void
    {
        $this->contract($this->emp(), ['ends_on' => '2026-12-30']);

        $this->assertCount(0, $this->run_(ContractExpiringProvider::class));
        $this->assertCount(1, $this->run_(ContractExpiringProvider::class, ['days' => 60]));
    }
}
