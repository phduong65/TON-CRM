<?php

namespace Tests\Unit\HrInbox;

use App\Models\AttendanceLog;
use App\Services\Hr\Inbox\HrInboxService;
use App\Services\Hr\Inbox\Providers\ActiveWithoutContractProvider;
use App\Services\Hr\Inbox\Providers\ContractTypeMismatchProvider;
use App\Services\Hr\Inbox\Providers\NextContractMustBeIndefiniteProvider;
use App\Services\Hr\Inbox\Providers\OvertimeCapProvider;
use App\Services\Hr\Inbox\Providers\ResignedContractOpenProvider;

class DisabledByDefaultProvidersTest extends InboxTestCase
{
    public function test_all_five_are_disabled_by_default(): void
    {
        $service = new HrInboxService;
        foreach ([ActiveWithoutContractProvider::class, ResignedContractOpenProvider::class, OvertimeCapProvider::class, NextContractMustBeIndefiniteProvider::class, ContractTypeMismatchProvider::class] as $class) {
            $this->assertFalse($service->effective(app($class))['enabled'], $class);
        }
    }

    public function test_active_without_contract(): void
    {
        $a = $this->emp();
        $b = $this->emp();
        $this->contract($b, ['starts_on' => '2026-01-01', 'ends_on' => '2027-01-01']);

        $tasks = $this->run_(ActiveWithoutContractProvider::class);
        $this->assertCount(1, $tasks);
        $this->assertSame($a->id, $tasks[0]->employeeId);
    }

    public function test_resigned_contract_open(): void
    {
        $e = $this->emp(['is_active' => false, 'resigned_on' => '2026-11-01']);
        $c = $this->contract($e, ['starts_on' => '2026-01-01', 'ends_on' => '2027-01-01']);
        $d = $this->emp(['is_active' => false, 'resigned_on' => '2026-11-01']);
        $this->contract($d, ['starts_on' => '2026-01-01', 'ends_on' => '2027-01-01', 'terminated_on' => '2026-11-01']);

        $tasks = $this->run_(ResignedContractOpenProvider::class);
        $this->assertCount(1, $tasks);
        $this->assertSame("resigned_contract:{$c->id}", $tasks[0]->key);
    }

    private function ot(int $id, string $date, float $h): void
    {
        $log = AttendanceLog::create(["employee_id" => $id, "work_date" => $date]);
        AttendanceLog::whereKey($log->id)->update(["overtime_hours" => $h]);
    }

    public function test_overtime_cap(): void
    {
        $e = $this->emp();
        $this->ot($e->id, '2026-11-02', 30);
        $this->ot($e->id, '2026-11-03', 15);
        $f = $this->emp();
        $this->ot($f->id, '2026-11-02', 5);

        $tasks = $this->run_(OvertimeCapProvider::class);
        $this->assertCount(1, $tasks);
        $this->assertSame($e->id, $tasks[0]->employeeId);
    }

    public function test_next_contract_must_be_indefinite(): void
    {
        $a = $this->emp();
        $this->contract($a, ['starts_on' => '2024-01-01', 'ends_on' => '2024-12-31']);
        $this->contract($a, ['starts_on' => '2025-01-01', 'ends_on' => '2026-12-31']);
        $b = $this->emp();
        $this->contract($b, ['starts_on' => '2024-01-01', 'ends_on' => '2024-12-31']);

        $tasks = $this->run_(NextContractMustBeIndefiniteProvider::class);
        $this->assertCount(1, $tasks);
        $this->assertSame("next_indefinite:{$a->id}", $tasks[0]->key);
    }

    public function test_contract_type_mismatch(): void
    {
        $a = $this->emp(['employment_type' => 'full_time']);
        $this->contract($a, ['type' => 'part_time', 'starts_on' => '2026-01-01', 'ends_on' => '2027-01-01']);
        $b = $this->emp(['employment_type' => 'full_time']);
        $this->contract($b, ['type' => 'fixed_12', 'starts_on' => '2026-01-01', 'ends_on' => '2027-01-01']);

        $tasks = $this->run_(ContractTypeMismatchProvider::class);
        $this->assertCount(1, $tasks);
        $this->assertSame($a->id, $tasks[0]->employeeId);
    }

    public function test_contract_type_mismatch_treats_new_part_time_types_as_part_time(): void
    {
        $full = $this->emp(['employment_type' => 'full_time']);
        $this->contract($full, ['type' => 'part_time_fixed_12', 'starts_on' => '2026-01-01', 'ends_on' => '2027-01-01']);
        $part = $this->emp(['employment_type' => 'part_time']);
        $this->contract($part, ['type' => 'part_time_indefinite', 'starts_on' => '2026-01-01']);

        $tasks = $this->run_(ContractTypeMismatchProvider::class);
        $this->assertCount(1, $tasks);
        $this->assertSame($full->id, $tasks[0]->employeeId);
    }
}
