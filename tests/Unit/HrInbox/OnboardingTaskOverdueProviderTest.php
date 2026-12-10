<?php

namespace Tests\Unit\HrInbox;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\Onboarding;
use App\Models\OnboardingTask;
use App\Models\Team;
use App\Models\User;
use App\Services\Hr\Inbox\HrInboxService;
use App\Services\Hr\Inbox\Providers\OnboardingTaskOverdueProvider;

class OnboardingTaskOverdueProviderTest extends InboxTestCase
{
    private function onboarding(Employee $e, string $status = 'active'): Onboarding
    {
        return Onboarding::create(['employee_id' => $e->id, 'template_name' => 'Mẫu', 'start_date' => '2026-11-01', 'status' => $status, 'total_tasks' => 0]);
    }

    private function task(Onboarding $o, string $due, array $x = []): OnboardingTask
    {
        return OnboardingTask::create($x + ['onboarding_id' => $o->id, 'phase' => 'day_one', 'title' => 'Việc '.$due, 'assignee_type' => 'hr', 'is_required' => true,
            'sort_order' => 1, 'due_date' => $due]);
    }

    public function test_groups_overdue_tasks_per_onboarding_with_stable_key(): void
    {
        $e = $this->emp();
        $o = $this->onboarding($e);
        $a = $this->task($o, '2026-11-10');
        $b = $this->task($o, '2026-11-15');
        $this->task($o, '2026-11-18');                                  // hôm nay: chưa quá hạn
        $this->task($o, '2026-11-01', ['done_at' => now()]);            // đã xong
        $this->task($o, '2026-12-01');                                  // chưa đến hạn

        $tasks = $this->run_(OnboardingTaskOverdueProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame("onboarding_overdue:{$o->id}:{$a->id}-{$b->id}", $tasks[0]->key);
        $this->assertSame('onboarding_task_overdue', $tasks[0]->type);
        $this->assertSame('2026-11-10', $tasks[0]->dueDate->toDateString());
        $this->assertSame('view-onboarding', $tasks[0]->actionPermission);
        $this->assertStringContainsString("/onboarding/{$o->id}", $tasks[0]->actionUrl);
        $this->assertSame($e->id, $tasks[0]->employeeId);
    }

    public function test_urgent_only_when_required_task_is_over_seven_days_late(): void
    {
        $late = $this->onboarding($this->emp());
        $this->task($late, '2026-11-10'); // 8 ngày
        $recent = $this->onboarding($this->emp());
        $this->task($recent, '2026-11-12'); // 6 ngày
        $optional = $this->onboarding($this->emp());
        $this->task($optional, '2026-11-01', ['is_required' => false]);

        $by = $this->run_(OnboardingTaskOverdueProvider::class)->keyBy(fn ($t) => (int) explode(':', $t->key)[1]);

        $this->assertSame('urgent', $by[$late->id]->severity);
        $this->assertSame('action', $by[$recent->id]->severity);
        $this->assertSame('action', $by[$optional->id]->severity);
    }

    public function test_cancelled_and_completed_onboardings_are_ignored(): void
    {
        $this->task($this->onboarding($this->emp(), 'cancelled'), '2026-11-01');
        $this->task($this->onboarding($this->emp(), 'completed'), '2026-11-01');

        $this->assertCount(0, $this->run_(OnboardingTaskOverdueProvider::class));
    }

    public function test_key_changes_when_overdue_set_changes_and_long_keys_are_hashed(): void
    {
        $o = $this->onboarding($this->emp());
        $first = $this->task($o, '2026-11-01');
        $before = $this->run_(OnboardingTaskOverdueProvider::class)[0]->key;
        $this->task($o, '2026-11-02');
        $after = $this->run_(OnboardingTaskOverdueProvider::class)[0]->key;
        $this->assertNotSame($before, $after);
        $this->assertSame("onboarding_overdue:{$o->id}:{$first->id}", $before);

        $big = $this->onboarding($this->emp());
        for ($i = 0; $i < 40; $i++) {
            $this->task($big, '2026-10-20');
        }
        $key = $this->run_(OnboardingTaskOverdueProvider::class)->first(fn ($t) => str_starts_with($t->key, "onboarding_overdue:{$big->id}:"))->key;
        $this->assertLessThanOrEqual(100, strlen($key));
    }

    public function test_other_branch_manager_does_not_see_it(): void
    {
        $this->task($this->onboarding($this->emp()), '2026-11-01');
        $other = Branch::create(['name' => 'Branch Z', 'code' => 'BZ', 'is_active' => true]);
        $team = Team::create(['branch_id' => $other->id, 'name' => 'Team Z', 'code' => 'TZ', 'is_active' => true, 'is_office' => true]);
        $manager = User::factory()->create();
        $manager->assignRole('manager');
        $this->emp(['user_id' => $manager->id, 'branch_id' => $other->id, 'team_id' => $team->id]);

        $this->assertCount(0, $this->run_(OnboardingTaskOverdueProvider::class, [], $manager));
        $this->assertCount(1, $this->run_(OnboardingTaskOverdueProvider::class));
    }

    public function test_provider_is_registered_and_enabled_by_default(): void
    {
        $service = new HrInboxService;

        $this->assertArrayHasKey('onboarding_task_overdue', $service->providers());
        $this->assertTrue($service->effective($service->providers()['onboarding_task_overdue'])['enabled']);
        $this->assertSame('onboarding', $service->providers()['onboarding_task_overdue']->category());
        $this->assertArrayHasKey('onboarding', config('hr-inbox.categories'));
        $this->assertSame('onboarding_task_overdue', HrInboxService::KEY_PREFIXES['onboarding_overdue']);
        $this->assertArrayHasKey('onboarding.index', config('hr-inbox.recurring_routes'));
    }

    public function test_task_can_be_found_by_key_for_resolution(): void
    {
        $o = $this->onboarding($this->emp());
        $t = $this->task($o, '2026-11-01');
        $key = "onboarding_overdue:{$o->id}:{$t->id}";

        $found = (new HrInboxService)->find($this->admin, $key);

        $this->assertNotNull($found);
        $this->assertSame($key, $found->key);
    }
}
