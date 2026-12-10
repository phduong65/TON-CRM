<?php

namespace Tests\Unit\HrInbox;

use App\Services\Hr\Inbox\Providers\ContractExpiredUnrenewedProvider;

class ContractExpiredUnrenewedProviderTest extends InboxTestCase
{
    public function test_expired_contract_without_replacement_is_urgent(): void
    {
        $e = $this->emp();
        $c = $this->contract($e, ['starts_on' => '2025-01-01', 'ends_on' => '2026-11-01']);

        $tasks = $this->run_(ContractExpiredUnrenewedProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame('urgent', $tasks[0]->severity);
        $this->assertSame("contract_expired:{$c->id}", $tasks[0]->key);
    }

    public function test_employee_with_effective_or_later_contract_is_not_reported(): void
    {
        $a = $this->emp();
        $this->contract($a, ['starts_on' => '2025-01-01', 'ends_on' => '2026-11-01']);
        $this->contract($a, ['starts_on' => '2026-11-02', 'ends_on' => '2027-11-01']);
        $b = $this->emp();
        $this->contract($b, ['starts_on' => '2025-01-01', 'ends_on' => '2026-11-01']);
        $this->contract($b, ['type' => 'indefinite', 'starts_on' => '2026-11-10', 'ends_on' => null]);

        $this->assertCount(0, $this->run_(ContractExpiredUnrenewedProvider::class));
    }

    public function test_outside_lookback_or_inactive_is_ignored(): void
    {
        $this->contract($this->emp(), ['starts_on' => '2020-01-01', 'ends_on' => '2021-01-01']);
        $this->contract($this->emp(['is_active' => false]), ['starts_on' => '2025-01-01', 'ends_on' => '2026-11-01']);

        $this->assertCount(0, $this->run_(ContractExpiredUnrenewedProvider::class));
    }
}
