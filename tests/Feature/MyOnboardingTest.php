<?php

namespace Tests\Feature;

use App\Services\Hr\Onboarding\OnboardingService;
use Carbon\Carbon;

class MyOnboardingTest extends OnboardingTestCase
{
    public function test_guest_is_redirected_and_user_without_permission_is_forbidden(): void
    {
        $this->get(route('my-onboarding.index'))->assertRedirect(route('login'));

        $nobody = \App\Models\User::factory()->create(); // không vai trò
        $this->actingAs($nobody)->get(route('my-onboarding.index'))->assertForbidden();
    }

    public function test_new_hire_sees_own_journey_and_self_tasks(): void
    {
        app(OnboardingService::class)->start($this->hire, $this->template(), [], Carbon::parse('2026-11-20'), $this->hr);

        $this->actingAs($this->staff)->get(route('my-onboarding.index'))->assertOk()
            ->assertSee('Hành trình của tôi')->assertSee('Tự đọc nội quy')->assertSee('Xem toàn bộ checklist');
    }

    public function test_user_without_journey_sees_empty_state(): void
    {
        $this->actingAs($this->otherStaff)->get(route('my-onboarding.index'))->assertOk()->assertSee('Bạn chưa có hành trình hội nhập')->assertSee('không có việc hội nhập nào đang chờ');
    }

    public function test_assignee_sees_only_assigned_open_tasks_with_minimal_info(): void
    {
        $o = app(OnboardingService::class)->start($this->hire, $this->template(), ['manager_user_id' => $this->manager->id, 'hr_owner_user_id' => $this->hr->id], Carbon::parse('2026-11-20'), $this->hr);
        $this->hire->hrProfile()->create(['date_of_birth' => '1990-01-01', 'identity_number' => 'SECRET-ID-777', 'bank_account' => 'SECRET-BANK-888']);

        $r = $this->actingAs($this->manager)->get(route('my-onboarding.index'))->assertOk();
        $r->assertSee('Đánh giá thử việc')->assertSee($this->hire->name)->assertSee($this->hire->code)->assertSee('Team A');
        $r->assertDontSee('SECRET-ID-777')->assertDontSee('SECRET-BANK-888')->assertDontSee('Báo các bên'); // việc của HR không hiện cho manager

        $task = $o->tasks()->where('title', 'Đánh giá thử việc')->first();
        $this->actingAs($this->manager)->post(route('onboarding-tasks.complete', $task))->assertRedirect();
        $this->actingAs($this->manager)->get(route('my-onboarding.index'))->assertOk()->assertDontSee('Đánh giá thử việc');
    }

    public function test_cancelled_journey_tasks_are_not_listed(): void
    {
        $svc = app(OnboardingService::class);
        $o = $svc->start($this->hire, $this->template(), ['manager_user_id' => $this->manager->id], Carbon::parse('2026-11-20'), $this->hr);
        $svc->cancel($o, $this->hr, 'Huỷ');

        $this->actingAs($this->manager)->get(route('my-onboarding.index'))->assertOk()->assertDontSee('Đánh giá thử việc');
    }
}
