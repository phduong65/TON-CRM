<?php

namespace Tests\Unit\HrInbox;

use App\Services\Hr\Inbox\Providers\ProbationOverrunProvider;

class ProbationOverrunProviderTest extends InboxTestCase
{
    public function test_probation_contract_longer_than_max_is_action(): void
    {
        $e = $this->emp(['employment_type' => 'full_time']);
        $c = $this->contract($e, ['type' => 'probation', 'starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']); // 91 ngày

        $tasks = $this->run_(ProbationOverrunProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame('action', $tasks[0]->severity);
        $this->assertSame("probation:{$e->id}:{$c->id}", $tasks[0]->key);
    }

    public function test_probation_employee_past_probation_without_official_contract_is_urgent(): void
    {
        $e = $this->emp(['employment_type' => 'probation']);
        $c = $this->contract($e, ['type' => 'probation', 'starts_on' => '2026-09-01', 'ends_on' => '2026-10-30']);

        $tasks = $this->run_(ProbationOverrunProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame('urgent', $tasks[0]->severity);
        $this->assertSame("probation:{$e->id}:{$c->id}", $tasks[0]->key);
    }

    public function test_official_contract_or_short_probation_is_not_reported(): void
    {
        $a = $this->emp(['employment_type' => 'probation']);
        $this->contract($a, ['type' => 'probation', 'starts_on' => '2026-09-01', 'ends_on' => '2026-10-30']);
        $this->contract($a, ['type' => 'fixed_12', 'starts_on' => '2026-10-31', 'ends_on' => '2027-10-30']);
        $b = $this->emp(['employment_type' => 'probation']);
        $this->contract($b, ['type' => 'probation', 'starts_on' => '2026-11-01', 'ends_on' => '2026-12-15']);

        $this->assertCount(0, $this->run_(ProbationOverrunProvider::class));
    }

    public function test_probation_without_contract_uses_joined_date_and_max_param(): void
    {
        $e = $this->emp(['employment_type' => 'probation', 'joined_at' => '2026-08-01']);

        $tasks = $this->run_(ProbationOverrunProvider::class);
        $this->assertSame("probation:{$e->id}:joined", $tasks[0]->key);
        $this->assertCount(0, $this->run_(ProbationOverrunProvider::class, ['max_days' => 200]));
    }
}
