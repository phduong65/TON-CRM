<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\HrReminderEvent;
use App\Models\HrTaskResolution;
use App\Models\Notification;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Tests\Unit\HrInbox\InboxTestCase;

class HrInboxNotifyTest extends InboxTestCase
{
    private User $otherManager;

    protected function setUp(): void
    {
        parent::setUp();
        $other = Branch::create(['name' => 'Branch B', 'code' => 'BB', 'is_active' => true]);
        $team = Team::create(['branch_id' => $other->id, 'name' => 'Team B', 'code' => 'TB', 'is_active' => true, 'is_office' => true]);
        $this->otherManager = User::factory()->create();
        $this->otherManager->assignRole('manager');
        $this->emp(['user_id' => $this->otherManager->id, 'branch_id' => $other->id, 'team_id' => $team->id]);
    }

    private function inboxNotifications(User $user)
    {
        return Notification::where('user_id', $user->id)->where('type', 'hr_inbox');
    }

    public function test_notifies_urgent_tasks_once_and_is_idempotent(): void
    {
        $c = $this->contract($this->emp(), ['starts_on' => '2025-01-01', 'ends_on' => '2026-11-01']);

        Artisan::call('hr:inbox-notify');
        Artisan::call('hr:inbox-notify');

        $this->assertSame(1, $this->inboxNotifications($this->admin)->count());
        $this->assertTrue(HrReminderEvent::where('event_key', "hr-inbox:contract_expired:{$c->id}:{$this->admin->id}")->exists());
        $this->assertTrue(HrReminderEvent::where('event_key', 'hr-inbox-digest:'.$this->admin->id.':2026-11-18')->exists());
    }

    public function test_does_not_notify_contract_expiring_or_non_urgent(): void
    {
        $this->contract($this->emp(), ['ends_on' => '2026-11-22']); // contract_expiring (urgent) - đã có hr:remind

        Artisan::call('hr:inbox-notify');

        $this->assertSame(0, $this->inboxNotifications($this->admin)->count());
        $this->assertSame(0, HrReminderEvent::where('event_key', 'like', 'hr-inbox:contract_expiring%')->count());
    }

    public function test_respects_scope_and_resolved_tasks(): void
    {
        $this->contract($this->emp(), ['starts_on' => '2025-01-01', 'ends_on' => '2026-11-01']);

        Artisan::call('hr:inbox-notify');

        $this->assertSame(1, $this->inboxNotifications($this->admin)->count());
        $this->assertSame(0, $this->inboxNotifications($this->otherManager)->count());

        // Việc đã xử lý thì không nhắc vào ngày hôm sau
        $task = (new \App\Services\Hr\Inbox\HrInboxService)->allTasks($this->admin)->first();
        HrTaskResolution::create(['task_key' => $task->key, 'task_type' => $task->type, 'resolved_at' => now()]);
        \Illuminate\Support\Carbon::setTestNow('2026-11-19 09:00:00');
        Artisan::call('hr:inbox-notify');
        $this->assertSame(1, $this->inboxNotifications($this->admin)->count());
    }

    public function test_new_day_with_new_urgent_task_creates_new_digest_only_for_fresh_tasks(): void
    {
        $this->contract($this->emp(), ['starts_on' => '2025-01-01', 'ends_on' => '2026-11-01']);
        Artisan::call('hr:inbox-notify');

        \Illuminate\Support\Carbon::setTestNow('2026-11-19 09:00:00');
        Artisan::call('hr:inbox-notify'); // không có việc mới -> không thông báo thêm
        $this->assertSame(1, $this->inboxNotifications($this->admin)->count());

        $this->contract($this->emp(), ['starts_on' => '2025-01-01', 'ends_on' => '2026-11-05']);
        Artisan::call('hr:inbox-notify');
        $this->assertSame(2, $this->inboxNotifications($this->admin)->count());
    }
}
