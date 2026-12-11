<?php

namespace Tests\Feature;

use App\Models\OnboardingTemplate;
use App\Models\OnboardingTemplateTask;
use Database\Seeders\OnboardingTemplateSeeder;
use Spatie\Activitylog\Models\Activity;

class OnboardingTemplatesTest extends OnboardingTestCase
{
    /** @return array<int, array{0: string, 1: string}> */
    private function routes(): array
    {
        $t = $this->template();
        $task = $t->tasks->first();

        return [
            ['get', route('onboarding-templates.index')], ['post', route('onboarding-templates.store')], ['put', route('onboarding-templates.update', $t)],
            ['delete', route('onboarding-templates.destroy', $t)], ['post', route('onboarding-templates.duplicate', $t)], ['post', route('onboarding-templates.toggle', $t)],
            ['post', route('onboarding-template-tasks.store', $t)], ['put', route('onboarding-template-tasks.update', $task)], ['delete', route('onboarding-template-tasks.destroy', $task)],
        ];
    }

    private function formData(array $o = []): array
    {
        return array_replace(['code' => 'MOI-1', 'name' => 'Mẫu mới', 'is_active' => 1, 'sort_order' => 5], $o);
    }

    private function taskData(array $o = []): array
    {
        return array_replace(['phase' => 'day_one', 'title' => 'Việc mới', 'assignee_role' => 'hr', 'due_anchor' => 'start', 'due_offset_days' => -5, 'is_required' => 1], $o);
    }

    public function test_guest_is_redirected_to_login_on_every_route(): void
    {
        foreach ($this->routes() as [$method, $url]) {
            $this->{$method}($url)->assertRedirect(route('login'));
        }
    }

    public function test_user_without_permission_gets_403_on_every_route(): void
    {
        foreach ([$this->staff, $this->manager] as $user) {
            foreach ($this->routes() as [$method, $url]) {
                $this->actingAs($user)->{$method}($url)->assertForbidden();
            }
        }
    }

    public function test_hr_creates_template_and_activity_is_logged(): void
    {
        $this->actingAs($this->hr)->post(route('onboarding-templates.store'), $this->formData(['scope' => ['employment_types' => ['probation'], 'team_ids' => [$this->teamA->id]]]))
            ->assertRedirect(route('onboarding-templates.index'));

        $template = OnboardingTemplate::where('code', 'MOI-1')->firstOrFail();
        $this->assertSame(['team_ids' => [$this->teamA->id], 'employment_types' => ['probation']], $template->scope);
        $this->assertFalse($template->auto_start);
        $this->assertSame($this->hr->id, $template->created_by);
        $this->assertTrue(Activity::where('description', 'created_onboarding_template')->exists());
        $this->actingAs($this->hr)->get(route('onboarding-templates.index'))->assertOk()->assertSee('Mẫu mới');
    }

    public function test_code_must_be_unique_even_after_soft_delete(): void
    {
        $t = $this->template(['code' => 'DUP']);
        $t->delete();

        $this->actingAs($this->hr)->post(route('onboarding-templates.store'), $this->formData(['code' => 'DUP']))->assertSessionHasErrors('code');
    }

    public function test_update_template_and_task_crud(): void
    {
        $t = $this->template();
        $this->actingAs($this->hr)->put(route('onboarding-templates.update', $t), $this->formData(['code' => $t->code, 'name' => 'Đổi tên', 'auto_start' => 1]))->assertSessionHasNoErrors();
        $this->assertSame('Đổi tên', $t->refresh()->name);
        $this->assertTrue($t->auto_start);

        $before = $t->tasks()->count();
        $this->actingAs($this->hr)->post(route('onboarding-template-tasks.store', $t), $this->taskData())->assertSessionHasNoErrors();
        $this->assertSame($before + 1, $t->tasks()->count());
        $task = $t->tasks()->where('title', 'Việc mới')->firstOrFail();
        $this->assertSame(-5, $task->due_offset_days); // offset âm được lưu có dấu
        $this->assertSame(70, (int) $task->sort_order);

        $this->actingAs($this->hr)->put(route('onboarding-template-tasks.update', $task), $this->taskData(['title' => 'Đã sửa', 'due_offset_days' => 7, 'assignee_role' => 'buddy']))->assertSessionHasNoErrors();
        $this->assertSame('Đã sửa', $task->refresh()->title);
        $this->assertSame(7, $task->due_offset_days);

        $this->actingAs($this->hr)->delete(route('onboarding-template-tasks.destroy', $task))->assertRedirect();
        $this->assertNull(OnboardingTemplateTask::find($task->id));
    }

    public function test_task_validation_rejects_bad_values(): void
    {
        $t = $this->template();
        foreach ([['phase' => 'x'], ['assignee_role' => 'ceo'], ['due_anchor' => 'later'], ['due_offset_days' => -61], ['due_offset_days' => 366], ['action_route' => 'users.index']] as $bad) {
            $this->actingAs($this->hr)->post(route('onboarding-template-tasks.store', $t), $this->taskData($bad))->assertSessionHasErrors(array_key_first($bad));
        }
        $this->actingAs($this->hr)->post(route('onboarding-template-tasks.store', $t), $this->taskData(['due_offset_days' => -60, 'action_route' => 'assets.index']))->assertSessionHasNoErrors();
    }

    public function test_duplicate_copies_tasks_and_is_disabled(): void
    {
        $t = $this->template(['code' => 'ORIG', 'auto_start' => true]);
        $this->actingAs($this->hr)->post(route('onboarding-templates.duplicate', $t))->assertRedirect();
        $this->actingAs($this->hr)->post(route('onboarding-templates.duplicate', $t))->assertRedirect();

        $copies = OnboardingTemplate::where('code', 'like', 'ORIG-COPY%')->orderBy('id')->get();
        $this->assertSame(['ORIG-COPY', 'ORIG-COPY2'], $copies->pluck('code')->all());
        $this->assertSame($t->tasks()->count(), $copies[0]->tasks()->count());
        $this->assertFalse($copies[0]->is_active);
        $this->assertFalse($copies[0]->auto_start);
        $this->assertSame($t->tasks->pluck('title')->all(), $copies[0]->tasks->pluck('title')->all());
    }

    public function test_toggle_and_delete(): void
    {
        $t = $this->template();
        $this->actingAs($this->hr)->post(route('onboarding-templates.toggle', $t))->assertRedirect();
        $this->assertFalse($t->refresh()->is_active);
        $this->actingAs($this->hr)->post(route('onboarding-templates.toggle', $t));
        $this->assertTrue($t->refresh()->is_active);

        $this->actingAs($this->hr)->delete(route('onboarding-templates.destroy', $t))->assertRedirect();
        $this->assertSoftDeleted('onboarding_templates', ['id' => $t->id]);
        $this->assertTrue(Activity::where('description', 'deleted_onboarding_template')->exists());
    }

    public function test_branch_scoped_template_cannot_be_managed_by_other_branch_manager(): void
    {
        // Người có manage-onboarding-templates nhưng chỉ có phạm vi chi nhánh A không được sửa mẫu chi nhánh B
        $scoped = $this->userWithRole('manager');
        $this->emp(['user_id' => $scoped->id]);
        $scoped->givePermissionTo('manage-onboarding-templates');
        $this->grantHrAccess($scoped);
        $b = $this->template(['branch_id' => $this->branchB->id]);

        $this->actingAs($scoped)->put(route('onboarding-templates.update', $b), $this->formData(['code' => $b->code, 'branch_id' => $this->branchB->id]))->assertForbidden();
        $this->actingAs($scoped)->post(route('onboarding-templates.store'), $this->formData(['branch_id' => $this->branchB->id]))->assertForbidden();
        $this->actingAs($scoped)->post(route('onboarding-templates.store'), $this->formData(['code' => 'OWN', 'branch_id' => $this->branchA->id]))->assertSessionHasNoErrors();
        $this->assertTrue(OnboardingTemplate::where('code', 'OWN')->exists());
    }

    public function test_seeder_creates_two_realistic_templates_and_is_idempotent(): void
    {
        $this->seed(OnboardingTemplateSeeder::class);
        $this->seed(OnboardingTemplateSeeder::class);

        $templates = OnboardingTemplate::withCount('tasks')->orderBy('sort_order')->get();
        $this->assertCount(2, $templates);
        foreach ($templates as $t) {
            $this->assertFalse($t->auto_start);
            $this->assertGreaterThanOrEqual(15, $t->tasks_count);
            $this->assertLessThanOrEqual(25, $t->tasks_count);
            $this->assertSame(6, $t->tasks()->distinct()->count('phase'));
            $this->assertTrue($t->tasks()->where('assignee_role', 'it')->where('action_route', 'assets.index')->exists());
            $this->assertEmpty($t->tasks()->whereNotNull('action_route')->pluck('action_route')->diff(array_keys(config('onboarding.action_routes')))->all());
        }
    }
}
