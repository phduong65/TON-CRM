<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\Onboarding;
use App\Models\OnboardingTask;
use App\Models\Setting;
use App\Services\Hr\Onboarding\OnboardingService;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

class OnboardingStartTest extends OnboardingTestCase
{
    private function service(): OnboardingService
    {
        return app(OnboardingService::class);
    }

    /** @return array<int, array{0: string, 1: string}> */
    private function routes(): array
    {
        $o = $this->service()->start($this->hire, $this->template(), [], Carbon::parse('2026-11-20'), $this->hr);
        $task = $o->tasks()->first();

        return [
            ['get', route('onboarding.index')], ['post', route('onboarding.store')], ['get', route('onboarding.show', $o)], ['put', route('onboarding.update', $o)],
            ['post', route('onboarding.cancel', $o)], ['get', route('onboarding.print', $o)], ['post', route('onboarding-tasks.complete', $task)],
            ['post', route('onboarding-tasks.reopen', $task)], ['put', route('onboarding-tasks.note', $task)], ['get', route('my-onboarding.index')],
        ];
    }

    public function test_guest_is_redirected_to_login_on_every_route(): void
    {
        foreach ($this->routes() as [$method, $url]) {
            $this->{$method}($url)->assertRedirect(route('login'));
        }
    }

    public function test_user_without_permission_gets_403_on_start_routes(): void
    {
        foreach ($this->routes() as [$method, $url]) {
            // staff có view-own-onboarding/complete-onboarding-tasks nên các route đó không phải 403 ở đây
            if (str_contains($url, '/my-onboarding') || str_contains($url, '/onboarding-tasks/')) {
                continue;
            }
            $this->actingAs($this->otherStaff)->{$method}($url)->assertForbidden();
        }
    }

    public function test_start_snapshots_every_template_task_with_assignees(): void
    {
        $buddy = $this->emp();
        $buddyUser = $this->userWithRole('staff');
        $buddy->update(['user_id' => $buddyUser->id]);
        $itUser = $this->userWithRole('hr');
        $template = $this->template();

        $o = $this->service()->start($this->hire, $template, ['hr_owner_user_id' => $this->hr->id, 'manager_user_id' => $this->manager->id, 'it_owner_user_id' => $itUser->id, 'buddy_employee_id' => $buddy->id],
            Carbon::parse('2026-11-20'), $this->hr);

        $this->assertSame('active', $o->status);
        $this->assertSame(6, $o->total_tasks);
        $this->assertSame(0, $o->done_tasks);
        $this->assertSame($template->name, $o->template_name);
        $tasks = $o->tasks()->get()->keyBy('title');
        $this->assertCount(6, $tasks);
        $this->assertSame($this->hr->id, $tasks['Báo các bên']->assignee_user_id);
        $this->assertSame($itUser->id, $tasks['Cấp thiết bị']->assignee_user_id);
        $this->assertSame($buddyUser->id, $tasks['Đón người mới']->assignee_user_id);
        $this->assertSame($this->staff->id, $tasks['Tự đọc nội quy']->assignee_user_id);
        $this->assertSame($this->manager->id, $tasks['Đánh giá thử việc']->assignee_user_id);
        $this->assertFalse($tasks['Việc phụ không bắt buộc']->is_required);
        $this->assertTrue(Activity::where('description', 'started_onboarding')->exists());
    }

    public function test_editing_or_deleting_template_after_start_does_not_change_running_onboarding(): void
    {
        $template = $this->template();
        $o = $this->service()->start($this->hire, $template, [], Carbon::parse('2026-11-20'), $this->hr);
        $titles = $o->tasks()->pluck('title')->all();
        $first = $template->tasks->first();

        $this->actingAs($this->hr)->put(route('onboarding-template-tasks.update', $first), ['phase' => 'day_one', 'title' => 'Tên khác hẳn', 'assignee_role' => 'it', 'due_anchor' => 'start', 'due_offset_days' => 30, 'is_required' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->delete(route('onboarding-template-tasks.destroy', $template->tasks->last()))->assertRedirect();
        $this->actingAs($this->hr)->delete(route('onboarding-templates.destroy', $template))->assertRedirect();

        $o->refresh();
        $this->assertSame($titles, $o->tasks()->pluck('title')->all());
        $this->assertSame(6, $o->total_tasks);
        $this->assertSame(6, OnboardingTask::where('onboarding_id', $o->id)->count());
        $this->assertSame('2026-11-18', $o->tasks()->first()->due_date->toDateString());
        $this->assertSame($template->name, $o->template_name);
        $this->actingAs($this->hr)->get(route('onboarding.show', $o))->assertOk()->assertSee('Báo các bên')->assertDontSee('Tên khác hẳn');
    }

    public function test_due_dates_use_negative_offsets_and_default_probation_days(): void
    {
        $o = $this->service()->start($this->hire, $this->template(), [], Carbon::parse('2026-11-20'), $this->hr);
        $due = $o->tasks()->get()->pluck('due_date', 'title')->map->toDateString();

        $this->assertSame('2026-11-18', $due['Báo các bên']);       // start - 2
        $this->assertSame('2026-11-20', $due['Cấp thiết bị']);      // start + 0
        $this->assertSame('2026-11-23', $due['Tự đọc nội quy']);    // start + 3
        $this->assertSame('2027-01-16', $due['Đánh giá thử việc']); // start + 60 - 3 (không có HĐ thử việc)
        $this->assertSame('2027-01-24', $due['Việc phụ không bắt buộc']); // start + 60 + 5
    }

    public function test_probation_end_anchor_uses_probation_contract_end_date(): void
    {
        EmployeeContract::create(['employee_id' => $this->hire->id, 'number' => 'HD-TV', 'type' => 'probation', 'starts_on' => '2026-11-20', 'ends_on' => '2026-12-31']);
        // HĐ đã chấm dứt không được dùng
        EmployeeContract::create(['employee_id' => $this->hire->id, 'number' => 'HD-OLD', 'type' => 'probation', 'starts_on' => '2026-11-25', 'ends_on' => '2027-06-30', 'terminated_on' => '2026-11-26']);

        $o = $this->service()->start($this->hire, $this->template(), [], Carbon::parse('2026-11-20'), $this->hr);
        $due = $o->tasks()->get()->pluck('due_date', 'title')->map->toDateString();

        $this->assertSame('2026-12-28', $due['Đánh giá thử việc']);
        $this->assertSame('2027-01-05', $due['Việc phụ không bắt buộc']);
    }

    public function test_probation_days_setting_overrides_default(): void
    {
        Setting::setValue('onboarding_default_probation_days', 30);
        $o = $this->service()->start($this->hire, $this->template(), [], Carbon::parse('2026-11-20'), $this->hr);

        $this->assertSame('2026-12-17', $o->tasks()->where('title', 'Đánh giá thử việc')->first()->due_date->toDateString());
    }

    public function test_cannot_start_twice_but_can_restart_after_cancel(): void
    {
        $template = $this->template();
        $this->actingAs($this->hr)->post(route('onboarding.store'), $this->startData($this->hire, $template))->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($this->hr)->post(route('onboarding.store'), $this->startData($this->hire, $template))->assertSessionHasErrors('employee_id');
        $this->assertSame(1, Onboarding::count());

        try {
            $this->service()->start($this->hire, $template, [], Carbon::parse('2026-11-20'), $this->hr);
            $this->fail('Phải chặn bắt đầu lần hai');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('employee_id', $e->errors());
        }

        $o = Onboarding::firstOrFail();
        $this->actingAs($this->hr)->post(route('onboarding.cancel', $o), ['reason' => 'Ứng viên đổi ý'])->assertRedirect(route('onboarding.index'));
        $this->assertSame('cancelled', $o->refresh()->status);
        $this->actingAs($this->hr)->post(route('onboarding.store'), $this->startData($this->hire, $template))->assertSessionHasNoErrors();
        $this->assertSame(2, Onboarding::count());
        $this->assertTrue(Activity::where('description', 'cancelled_onboarding')->exists());
    }

    public function test_store_uses_default_owners_when_left_blank(): void
    {
        $leader = $this->userWithRole('team_leader');
        $this->emp(['user_id' => $leader->id]);

        $this->actingAs($this->hr)->post(route('onboarding.store'), $this->startData())->assertSessionHasNoErrors();
        $o = Onboarding::firstOrFail();

        $this->assertSame($this->hr->id, $o->hr_owner_user_id);          // người thao tác
        $this->assertSame($leader->id, $o->manager_user_id);             // team_leader cùng phòng
        $this->assertNull($o->it_owner_user_id);
    }

    public function test_default_manager_falls_back_to_branch_manager_and_uses_few_queries(): void
    {
        $e = $this->hire;
        $this->hr->can('start-onboarding'); // nạp sẵn quyền để không tính vào số query đo
        \DB::enableQueryLog();
        $owners = $this->service()->defaultOwners($e, $this->hr);
        $queries = count(\DB::getQueryLog());
        \DB::disableQueryLog();

        $this->assertSame($this->manager->id, $owners['manager_user_id']);
        $this->assertLessThanOrEqual(2, $queries);
    }

    public function test_template_must_have_tasks_and_be_active(): void
    {
        $empty = \App\Models\OnboardingTemplate::create(['code' => 'EMPTY', 'name' => 'Rỗng', 'is_active' => true]);
        $off = $this->template(['is_active' => false]);

        $this->actingAs($this->hr)->post(route('onboarding.store'), $this->startData($this->hire, $empty))->assertSessionHasErrors('template_id');
        $this->actingAs($this->hr)->post(route('onboarding.store'), $this->startData($this->hire, $off))->assertSessionHasErrors('template_id');
        $this->assertSame(0, Onboarding::count());
    }

    public function test_match_template_prefers_most_specific_scope(): void
    {
        $general = $this->template(['name' => 'Chung', 'sort_order' => 1]);
        $byType = $this->template(['name' => 'Theo loại', 'sort_order' => 5, 'scope' => ['employment_types' => ['full_time']]]);
        $byTeam = $this->template(['name' => 'Theo phòng', 'sort_order' => 9, 'scope' => ['team_ids' => [$this->teamA->id]]]);
        $position = \App\Models\Position::create(['name' => 'Bartender']);
        $byPosition = $this->template(['name' => 'Theo chức danh', 'sort_order' => 20, 'scope' => ['position_ids' => [$position->id]]]);
        $other = $this->template(['name' => 'Phòng khác', 'scope' => ['team_ids' => [$this->teamB->id]]]);
        $this->template(['name' => 'Tắt', 'is_active' => false, 'scope' => ['position_ids' => [$position->id]]]);
        $branchB = $this->template(['name' => 'Chi nhánh B', 'branch_id' => $this->branchB->id, 'scope' => ['position_ids' => [$position->id]]]);

        $svc = $this->service();
        $this->assertSame($byTeam->id, $svc->matchTemplate($this->hire)->id);
        $this->hire->update(['position_id' => $position->id]);
        $this->assertSame($byPosition->id, $svc->matchTemplate($this->hire->refresh())->id);
        $this->hire->update(['team_id' => $this->teamB->id, 'branch_id' => $this->branchB->id, 'position_id' => null]);
        $this->assertSame($other->id, $svc->matchTemplate($this->hire->refresh())->id);
        $this->hire->update(['position_id' => $position->id]);
        $this->assertSame($branchB->id, $svc->matchTemplate($this->hire->refresh())->id);

        $part = $this->emp(['employment_type' => 'part_time', 'team_id' => $this->teamA->id]);
        $this->assertSame($byTeam->id, $svc->matchTemplate($part)->id);
        $byTeam->update(['is_active' => false]);
        $this->assertSame($general->id, $svc->matchTemplate($part)->id);   // chung (sort_order 1) thắng 'Theo loại' không khớp part_time
        $this->assertSame($other->id, $svc->matchTemplate($this->emp(['team_id' => $this->teamB->id, 'branch_id' => $this->branchA->id]))->id);
    }

    public function test_tie_goes_to_smaller_sort_order(): void
    {
        $this->template(['name' => 'Lớn', 'sort_order' => 9]);
        $small = $this->template(['name' => 'Nhỏ', 'sort_order' => 1]);

        $this->assertSame($small->id, $this->service()->matchTemplate($this->hire)->id);
    }

    public function test_auto_start_runs_only_when_template_enables_it(): void
    {
        $template = $this->template(['auto_start' => false]);
        $this->assertNull($this->service()->autoStart($this->hire, $this->hr));
        $this->assertSame(0, Onboarding::count());

        $template->update(['auto_start' => true]);
        $o = $this->service()->autoStart($this->hire, $this->hr);
        $this->assertNotNull($o);
        $this->assertSame('2026-11-20', $o->start_date->toDateString()); // ngày vào làm của nhân viên
        $this->assertNull($this->service()->autoStart($this->hire, $this->hr)); // lần hai không làm gì
        $this->assertSame(1, Onboarding::count());
    }

    private function employeePayload(string $code): array
    {
        return ['code' => $code, 'name' => 'Người mới '.$code, 'email' => strtolower($code).'@example.test', 'branch_id' => $this->branchA->id, 'team_id' => $this->teamA->id,
            'employment_type' => 'full_time', 'joined_at' => '2026-11-18', 'date_of_birth' => '1995-01-02', 'identity_number' => 'ID-'.$code, 'identity_issued_on' => '2020-02-03',
            'address' => 'Địa chỉ', 'emergency_name' => 'Người thân', 'emergency_phone' => '0900000000', 'dependents_count' => 0, 'bank_name' => 'NH', 'bank_account' => 'TK-'.$code];
    }

    public function test_creating_employee_auto_starts_onboarding_when_enabled(): void
    {
        $this->template(['auto_start' => true]);
        $this->actingAs($this->hr)->post(route('employees.store'), $this->employeePayload('AUTO-1'))->assertSessionHasNoErrors()->assertRedirect();

        $employee = Employee::where('code', 'AUTO-1')->firstOrFail();
        $this->assertSame(1, Onboarding::where('employee_id', $employee->id)->count());
    }

    public function test_creating_employee_does_not_start_onboarding_by_default(): void
    {
        $this->template(['auto_start' => false]);
        $this->actingAs($this->hr)->post(route('employees.store'), $this->employeePayload('AUTO-2'))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertNotNull(Employee::where('code', 'AUTO-2')->first());
        $this->assertSame(0, Onboarding::count());
    }

    public function test_employee_creation_still_succeeds_when_onboarding_fails(): void
    {
        $this->mock(OnboardingService::class, fn ($m) => $m->shouldReceive('autoStart')->andThrow(new \RuntimeException('lỗi giả lập')));

        $this->actingAs($this->hr)->post(route('employees.store'), $this->employeePayload('AUTO-3'))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertNotNull(Employee::where('code', 'AUTO-3')->first());
        $this->assertSame(0, Onboarding::count());
    }

    public function test_branch_scope_on_start_and_view(): void
    {
        $template = $this->template();
        // manager chi nhánh A không bắt đầu được cho nhân viên chi nhánh B
        $this->actingAs($this->manager)->post(route('onboarding.store'), $this->startData($this->hireB, $template))->assertSessionHasErrors('employee_id');
        $this->assertSame(0, Onboarding::count());
        // manager B làm được cho chi nhánh B; manager A không xem/sửa/in được
        $this->actingAs($this->managerB)->post(route('onboarding.store'), $this->startData($this->hireB, $template))->assertSessionHasNoErrors();
        $o = Onboarding::firstOrFail();
        $this->actingAs($this->manager)->get(route('onboarding.show', $o))->assertForbidden();
        $this->actingAs($this->manager)->get(route('onboarding.print', $o))->assertForbidden();
        $this->actingAs($this->manager)->put(route('onboarding.update', $o), ['hr_owner_user_id' => $this->hr->id])->assertForbidden();
        $this->actingAs($this->manager)->post(route('onboarding.cancel', $o), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->manager)->get(route('onboarding.index'))->assertOk()->assertDontSee($this->hireB->name);
        $this->actingAs($this->managerB)->get(route('onboarding.show', $o))->assertOk();
        $this->actingAs($this->admin)->get(route('onboarding.print', $o))->assertOk()->assertSee('Checklist hội nhập');
    }

    public function test_template_of_other_branch_is_rejected(): void
    {
        $b = $this->template(['branch_id' => $this->branchB->id]);

        $this->actingAs($this->hr)->post(route('onboarding.store'), $this->startData($this->hire, $b))->assertSessionHasErrors('template_id');
    }

    public function test_update_owners_reassigns_only_open_tasks_of_changed_role(): void
    {
        $o = $this->service()->start($this->hire, $this->template(), ['hr_owner_user_id' => $this->hr->id, 'manager_user_id' => $this->manager->id], Carbon::parse('2026-11-20'), $this->hr);
        $done = $o->tasks()->where('title', 'Báo các bên')->first();
        $this->service()->complete($done, $this->hr);

        $this->actingAs($this->admin)->put(route('onboarding.update', $o), ['hr_owner_user_id' => $this->admin->id])->assertSessionHasNoErrors();

        $this->assertSame($this->hr->id, $done->refresh()->assignee_user_id);                 // việc đã xong giữ nguyên
        $this->assertSame($this->admin->id, $o->tasks()->where('title', 'Việc phụ không bắt buộc')->first()->assignee_user_id);
        $this->assertSame($this->manager->id, $o->tasks()->where('title', 'Đánh giá thử việc')->first()->assignee_user_id); // vai trò khác không đổi
        $this->assertSame($this->admin->id, $o->refresh()->hr_owner_user_id);
        $this->assertTrue(Activity::where('description', 'updated_onboarding_owners')->exists());
    }

    public function test_sync_self_assignee_fills_empty_self_tasks(): void
    {
        $noAccount = $this->emp(['joined_at' => '2026-11-20']);
        $o = $this->service()->start($noAccount, $this->template(), [], Carbon::parse('2026-11-20'), $this->hr);
        $self = $o->tasks()->where('assignee_type', 'self')->first();
        $this->assertNull($self->assignee_user_id);

        $user = $this->userWithRole('staff');
        $noAccount->update(['user_id' => $user->id]);
        $this->assertSame(1, $this->service()->syncSelfAssignee($noAccount->refresh()));
        $this->assertSame($user->id, $self->refresh()->assignee_user_id);
    }

    public function test_index_renders_prepare_block_and_filters(): void
    {
        $this->template();
        $o = $this->service()->start($this->hire, $this->template(), [], Carbon::parse('2026-11-20'), $this->hr);
        $newHire = $this->emp(['name' => 'Người Chưa Có Hành Trình', 'joined_at' => '2026-11-10']);

        $r = $this->actingAs($this->hr)->get(route('onboarding.index'))->assertOk();
        $r->assertSee('Chuẩn bị hội nhập')->assertSee('Người Chưa Có Hành Trình')->assertSee($this->hire->name)->assertSee('Xem checklist');
        $this->actingAs($this->hr)->get(route('onboarding.index', ['view' => 'card']))->assertOk()->assertSee($this->hire->name);
        $this->actingAs($this->hr)->get(route('onboarding.index', ['status' => 'completed']))->assertOk()->assertDontSee($this->hire->name.'</a>', false);
        $this->actingAs($this->hr)->get(route('onboarding-templates.index'))->assertOk();
        $this->assertNotNull($o);
        $this->assertNotNull($newHire);
    }
}
