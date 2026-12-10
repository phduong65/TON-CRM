<?php

namespace Tests\Unit\HrInbox;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\Team;
use App\Models\User;
use App\Services\Hr\Inbox\HrInboxService;
use App\Services\Hr\Inbox\Providers\ResignedAccountOpenProvider;
use Database\Seeders\StaffAccountPermissionsSeeder;

class ResignedAccountOpenProviderTest extends InboxTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StaffAccountPermissionsSeeder::class);
    }

    private function resigned(string $status = 'active', string $resignedOn = '2026-11-10'): Employee
    {
        $user = User::factory()->create(['status' => $status]);

        return $this->emp(['user_id' => $user->id, 'is_active' => false, 'resigned_on' => $resignedOn]);
    }

    public function test_resigned_employee_with_open_account_is_reported_as_urgent(): void
    {
        $e = $this->resigned();

        $tasks = $this->run_(ResignedAccountOpenProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame("account_open:{$e->id}:{$e->user_id}", $tasks[0]->key);
        $this->assertSame('urgent', $tasks[0]->severity);
        $this->assertSame('resigned_account_open', $tasks[0]->type);
        $this->assertSame('2026-11-10', $tasks[0]->dueDate->toDateString());
        $this->assertSame('provision-staff-accounts', $tasks[0]->actionPermission);
        $this->assertStringContainsString('status=resigned_open', $tasks[0]->actionUrl);
    }

    public function test_locked_active_or_account_less_employees_are_ignored(): void
    {
        $this->resigned('inactive');
        $this->resigned('pending');
        $this->emp(['user_id' => User::factory()->create(['status' => 'active'])->id]);
        $this->emp(['is_active' => false, 'resigned_on' => '2026-11-10']);

        $this->assertCount(0, $this->run_(ResignedAccountOpenProvider::class));
    }

    public function test_manager_of_another_branch_does_not_see_it(): void
    {
        $this->resigned();
        $other = Branch::create(['name' => 'Branch Z', 'code' => 'BZ', 'is_active' => true]);
        $team = Team::create(['branch_id' => $other->id, 'name' => 'Team Z', 'code' => 'TZ', 'is_active' => true, 'is_office' => true]);
        $manager = User::factory()->create();
        $manager->assignRole('manager');
        $this->emp(['user_id' => $manager->id, 'branch_id' => $other->id, 'team_id' => $team->id]);

        $this->assertCount(0, $this->run_(ResignedAccountOpenProvider::class, [], $manager));
        $this->assertCount(1, $this->run_(ResignedAccountOpenProvider::class));
    }

    public function test_provider_is_registered_and_enabled_by_default(): void
    {
        $service = new HrInboxService;

        $this->assertArrayHasKey('resigned_account_open', $service->providers());
        $this->assertTrue($service->effective($service->providers()['resigned_account_open'])['enabled']);
        $this->assertSame('account', $service->providers()['resigned_account_open']->category());
        $this->assertArrayHasKey('account', config('hr-inbox.categories'));
        $this->assertSame('resigned_account_open', HrInboxService::KEY_PREFIXES['account_open']);
        $this->assertArrayHasKey('staff-accounts.index', config('hr-inbox.recurring_routes'));
        $this->assertArrayHasKey('staff-accounts.index', config('onboarding.action_routes'));
    }

    public function test_task_is_found_by_its_key_and_disappears_once_locked(): void
    {
        $e = $this->resigned();
        $service = new HrInboxService;
        $key = "account_open:{$e->id}:{$e->user_id}";

        $this->assertNotNull($service->find($this->admin, $key));

        $e->user->update(['status' => 'inactive']);
        $this->assertNull((new HrInboxService)->find($this->admin, $key));
    }
}
