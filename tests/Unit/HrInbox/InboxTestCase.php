<?php

namespace Tests\Unit\HrInbox;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\EmployeeDocumentType;
use App\Models\Team;
use App\Models\User;
use App\Services\Hr\Inbox\HrInboxService;
use Carbon\Carbon;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Database\Seeders\HrInboxPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/** Nền chung cho test provider: "hôm nay" cố định = Thứ Tư 2026-11-18. */
abstract class InboxTestCase extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;

    protected Team $team;

    protected User $admin;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Carbon::setTestNow('2026-11-18 09:00:00');
        $this->seed(HrFoundationPermissionsSeeder::class);
        $this->seed(HrInboxPermissionsSeeder::class);
        EmployeeDocumentType::withTrashed()->forceDelete(); // loại giấy tờ mặc định (migration) làm nhiễu test
        $this->branch = Branch::create(['name' => 'Branch A', 'code' => 'BA', 'is_active' => true]);
        $this->team = Team::create(['branch_id' => $this->branch->id, 'name' => 'Team A', 'code' => 'TA', 'is_active' => true, 'is_office' => true]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function emp(array $o = []): Employee
    {
        $n = ++$this->seq;

        return Employee::create($o + ['code' => 'E'.$n, 'name' => 'Nhân viên '.$n, 'branch_id' => $this->branch->id, 'team_id' => $this->team->id,
            'is_active' => true, 'employment_type' => 'full_time', 'is_office' => true, 'joined_at' => '2025-01-01']);
    }

    protected function contract(Employee $e, array $o = []): EmployeeContract
    {
        return EmployeeContract::create($o + ['employee_id' => $e->id, 'number' => 'HD-'.(++$this->seq), 'type' => 'fixed_12',
            'starts_on' => '2025-12-01', 'ends_on' => '2026-12-01']);
    }

    /** @return Collection<int, \App\Services\Hr\Inbox\HrTask> */
    protected function run_(string $providerClass, array $params = [], ?User $user = null): Collection
    {
        $service = new HrInboxService;
        $provider = app($providerClass);
        $conf = $service->effective($provider);

        return collect($provider->collect($service->context($user ?? $this->admin, array_merge($conf['params'], $params))))->values();
    }
}
