<?php

namespace Tests\Feature;

use App\Models\Onboarding;
use App\Models\OnboardingTask;
use App\Services\Hr\Onboarding\OnboardingService;
use Carbon\Carbon;
use Spatie\Activitylog\Models\Activity;

class OnboardingTaskCompletionTest extends OnboardingTestCase
{
    private Onboarding $onboarding;

    protected function setUp(): void
    {
        parent::setUp();
        $this->onboarding = app(OnboardingService::class)->start($this->hire, $this->template(),
            ['hr_owner_user_id' => $this->hr->id, 'manager_user_id' => $this->manager->id], Carbon::parse('2026-11-20'), $this->hr);
    }

    private function task(string $title): OnboardingTask
    {
        return $this->onboarding->tasks()->where('title', $title)->firstOrFail();
    }

    public function test_assignee_ticks_their_own_task_and_progress_is_counted(): void
    {
        $task = $this->task('Tự đọc nội quy'); // phụ trách: chính người mới ($this->staff)

        $this->actingAs($this->staff)->post(route('onboarding-tasks.complete', $task), ['note' => 'Đã đọc xong'])->assertRedirect();

        $task->refresh();
        $this->assertNotNull($task->done_at);
        $this->assertSame($this->staff->id, $task->done_by);
        $this->assertSame('Đã đọc xong', $task->note);
        $this->assertSame(1, $this->onboarding->refresh()->done_tasks);
        $this->assertSame(6, $this->onboarding->total_tasks);
        $this->assertSame('active', $this->onboarding->status);
        $this->assertTrue(Activity::where('description', 'completed_onboarding_task')->exists());
    }

    public function test_other_staff_gets_403_and_nothing_changes(): void
    {
        $task = $this->task('Báo các bên'); // việc của HR
        foreach ([$this->otherStaff, $this->staff] as $user) { // staff là người mới nhưng việc này không phải của họ
            $this->actingAs($user)->post(route('onboarding-tasks.complete', $task))->assertForbidden();
            $this->actingAs($user)->post(route('onboarding-tasks.reopen', $task))->assertForbidden();
            $this->actingAs($user)->put(route('onboarding-tasks.note', $task), ['note' => 'x'])->assertForbidden();
        }
        $this->assertNull($task->refresh()->done_at);
    }

    public function test_hr_can_tick_any_task_in_scope_and_out_of_scope_is_403(): void
    {
        $task = $this->task('Cấp thiết bị'); // chưa có người phụ trách: chỉ HR tick được
        $this->assertNull($task->assignee_user_id);

        $this->actingAs($this->manager)->post(route('onboarding-tasks.complete', $task))->assertRedirect(); // manager cùng chi nhánh = trong phạm vi
        $this->assertNotNull($task->refresh()->done_at);

        $other = $this->task('Đón người mới');
        $this->actingAs($this->managerB)->post(route('onboarding-tasks.complete', $other))->assertForbidden(); // chi nhánh B
        $this->assertNull($other->refresh()->done_at);
        $this->actingAs($this->hr)->post(route('onboarding-tasks.complete', $other))->assertRedirect();
        $this->assertNotNull($other->refresh()->done_at);
    }

    public function test_completing_twice_counts_once(): void
    {
        $task = $this->task('Báo các bên');
        $this->actingAs($this->hr)->post(route('onboarding-tasks.complete', $task));
        $doneAt = $task->refresh()->done_at;
        Carbon::setTestNow('2026-11-19 10:00:00');
        $this->actingAs($this->hr)->post(route('onboarding-tasks.complete', $task));

        $this->assertSame(1, $this->onboarding->refresh()->done_tasks);
        $this->assertEquals($doneAt, $task->refresh()->done_at);
        $this->assertSame(1, Activity::where('description', 'completed_onboarding_task')->count());
    }

    public function test_reopen_clears_completion_and_recounts(): void
    {
        $task = $this->task('Báo các bên');
        $this->actingAs($this->hr)->post(route('onboarding-tasks.complete', $task));
        $this->actingAs($this->hr)->post(route('onboarding-tasks.reopen', $task))->assertRedirect();

        $task->refresh();
        $this->assertNull($task->done_at);
        $this->assertNull($task->done_by);
        $this->assertSame(0, $this->onboarding->refresh()->done_tasks);
        $this->actingAs($this->hr)->post(route('onboarding-tasks.reopen', $task))->assertRedirect(); // mở lại việc chưa xong: không làm gì
        $this->assertTrue(Activity::where('description', 'reopened_onboarding_task')->exists());
    }

    public function test_onboarding_completes_when_all_required_tasks_are_done_and_reopens_on_undo(): void
    {
        $required = $this->onboarding->tasks()->where('is_required', true)->get();
        $this->assertCount(5, $required);
        foreach ($required as $i => $task) {
            $this->actingAs($this->hr)->post(route('onboarding-tasks.complete', $task))->assertRedirect();
            $this->assertSame($i < 4 ? 'active' : 'completed', $this->onboarding->refresh()->status);
        }
        $this->assertSame(5, $this->onboarding->done_tasks);
        $this->assertNotNull($this->onboarding->completed_at);

        $this->actingAs($this->hr)->post(route('onboarding-tasks.reopen', $required->first()))->assertRedirect();
        $this->onboarding->refresh();
        $this->assertSame('active', $this->onboarding->status);
        $this->assertNull($this->onboarding->completed_at);
        $this->assertSame(4, $this->onboarding->done_tasks);
    }

    public function test_optional_task_does_not_block_completion(): void
    {
        foreach ($this->onboarding->tasks()->where('is_required', true)->get() as $task) {
            app(OnboardingService::class)->complete($task, $this->hr);
        }

        $this->assertSame('completed', $this->onboarding->refresh()->status);
        $this->assertNull($this->task('Việc phụ không bắt buộc')->done_at);
    }

    public function test_cancelled_onboarding_rejects_ticking(): void
    {
        app(OnboardingService::class)->cancel($this->onboarding, $this->hr, 'Huỷ thử');
        $task = $this->task('Báo các bên');

        $this->actingAs($this->hr)->post(route('onboarding-tasks.complete', $task))->assertSessionHasErrors('task');
        $this->assertNull($task->refresh()->done_at);
    }

    public function test_note_can_be_saved_by_assignee(): void
    {
        $task = $this->task('Tự đọc nội quy');
        $this->actingAs($this->staff)->put(route('onboarding-tasks.note', $task), ['note' => 'Cần hỏi thêm mục 3'])->assertRedirect();

        $this->assertSame('Cần hỏi thêm mục 3', $task->refresh()->note);
        $this->actingAs($this->staff)->put(route('onboarding-tasks.note', $task), ['note' => str_repeat('a', 1001)])->assertSessionHasErrors('note');
    }

    public function test_show_page_for_owner_hr_and_stranger(): void
    {
        // người mới xem được hành trình của chính mình; người khác không có view-onboarding thì 403
        $this->actingAs($this->staff)->get(route('onboarding.show', $this->onboarding))->assertOk()->assertSee('Tự đọc nội quy');
        $this->actingAs($this->otherStaff)->get(route('onboarding.show', $this->onboarding))->assertForbidden();
        $this->actingAs($this->hr)->get(route('onboarding.show', $this->onboarding))->assertOk()->assertSee('Đổi người phụ trách')->assertSee('Báo các bên');
        $this->actingAs($this->hr)->get(route('onboarding.print', $this->onboarding))->assertOk();
    }

    public function test_overdue_task_is_flagged_on_show_page(): void
    {
        Carbon::setTestNow('2026-11-25 09:00:00');

        $this->actingAs($this->hr)->get(route('onboarding.show', $this->onboarding))->assertOk()->assertSee('Quá hạn');
    }
}
