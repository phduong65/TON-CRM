<?php

namespace Tests\Unit\HrInbox;

use App\Models\HrRecurringTask;
use App\Services\Hr\Inbox\Providers\RecurringProvider;
use Carbon\Carbon;

class RecurringProviderTest extends InboxTestCase
{
    private function task(array $o = []): HrRecurringTask
    {
        return HrRecurringTask::create($o + ['name' => 'Chốt công', 'day_of_month' => 20, 'remind_before_days' => 3, 'shift_weekend' => true, 'is_active' => true, 'sort_order' => 0]);
    }

    public function test_shows_within_reminder_window_and_overdue_is_urgent(): void
    {
        $t = $this->task(); // hạn 20/11 (Thứ Sáu), nhắc từ 17/11
        $tasks = $this->run_(RecurringProvider::class);
        $this->assertCount(1, $tasks);
        $this->assertSame("recurring:{$t->id}:2026-11", $tasks[0]->key);
        $this->assertSame('action', $tasks[0]->severity);

        Carbon::setTestNow('2026-11-23 09:00:00');
        $this->assertSame('urgent', $this->run_(RecurringProvider::class)[0]->severity);
    }

    public function test_hidden_before_window_inactive_or_other_branch(): void
    {
        $this->task(['day_of_month' => 28]);
        $this->task(['is_active' => false]);
        $this->assertCount(0, $this->run_(RecurringProvider::class));

        $manager = \App\Models\User::factory()->create();
        $manager->assignRole('manager');
        $other = \App\Models\Branch::create(['name' => 'B2', 'code' => 'B2', 'is_active' => true]);
        $this->task(['branch_id' => $other->id]);
        $this->emp(['user_id' => $manager->id]);
        $this->assertCount(0, $this->run_(RecurringProvider::class, [], $manager->fresh()));
    }

    public function test_target_route_outside_whitelist_has_no_action(): void
    {
        $this->task(['target_route' => 'users.index']);
        $this->assertNull($this->run_(RecurringProvider::class)[0]->actionUrl);
    }

    public function test_resolved_current_period_moves_to_next_month_key_and_due(): void
    {
        $t = $this->task(['day_of_month' => 15, 'remind_before_days' => 31]); // hạn 15/11 đã qua (Th4 18/11)
        $this->assertSame('urgent', $this->run_(RecurringProvider::class)[0]->severity);

        \App\Models\HrTaskResolution::create(['task_key' => "recurring:{$t->id}:2026-11", 'task_type' => 'recurring', 'resolved_at' => now()]);
        $tasks = $this->run_(RecurringProvider::class);
        $this->assertCount(1, $tasks);
        $this->assertSame("recurring:{$t->id}:2026-12", $tasks[0]->key);
        $this->assertSame('2026-12-15', $tasks[0]->dueDate->toDateString());
        $this->assertSame('action', $tasks[0]->severity);
    }

    public function test_unresolved_overdue_keeps_current_period_as_urgent(): void
    {
        $t = $this->task(['day_of_month' => 6, 'remind_before_days' => 3]);
        $task = $this->run_(RecurringProvider::class)[0];
        $this->assertSame("recurring:{$t->id}:2026-11", $task->key);
        $this->assertSame(-12, $task->daysLeft(\Carbon\CarbonImmutable::today()));
        $this->assertSame('urgent', $task->severity);
    }

    public function test_upcoming_lists_every_active_task_even_outside_reminder_window_with_weekend_note(): void
    {
        $this->task(['name' => 'Xa', 'day_of_month' => 28, 'remind_before_days' => 1]);
        $this->task(['name' => 'Quá hạn', 'day_of_month' => 6, 'remind_before_days' => 1]);
        $this->task(['name' => 'Tắt', 'is_active' => false]);
        $this->assertCount(0, $this->run_(RecurringProvider::class)->where('title', 'Xa'));

        $upcoming = (new \App\Services\Hr\Inbox\HrInboxService)->recurringUpcoming($this->admin);
        $this->assertSame(['Quá hạn', 'Xa'], $upcoming->pluck('title')->sort()->values()->all());
        $x = $upcoming->firstWhere('title', 'Xa');
        $this->assertSame('2026-11-30', $x->dueDate->toDateString()); // 28/11 là Thứ Bảy, shift_weekend=true -> Thứ Hai 30/11
        $this->assertStringContainsString('ngày 28/11 là Thứ Bảy → chuyển sang Thứ Hai 30/11', $x->basis);
    }
}
