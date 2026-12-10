<?php

namespace Tests\Feature;

use App\Models\Onboarding;
use App\Models\User;
use App\Services\Hr\Onboarding\OnboardingService;
use Carbon\Carbon;
use Spatie\Activitylog\Models\Activity;

class BatchBOnboardingFixesTest extends OnboardingTestCase
{
    private Onboarding $onboarding;

    protected function setUp(): void
    {
        parent::setUp();
        $this->onboarding = app(OnboardingService::class)->start($this->hire, $this->template(),
            ['hr_owner_user_id' => $this->hr->id, 'manager_user_id' => $this->manager->id], Carbon::parse('2026-11-20'), $this->hr);
    }

    public function test_show_route_is_blocked_by_middleware_without_any_onboarding_permission(): void
    {
        $nobody = User::factory()->create();
        $this->assertTrue($nobody->getAllPermissions()->isEmpty());

        $this->actingAs($nobody)->get(route('onboarding.show', $this->onboarding))->assertForbidden();
        $this->assertContains('Spatie\Permission\Middleware\PermissionMiddleware:view-onboarding|view-own-onboarding',
            app('router')->getRoutes()->getByName('onboarding.show')->gatherMiddleware());
        $this->actingAs($this->hr)->get(route('onboarding.show', $this->onboarding))->assertOk();
        $this->actingAs($this->staff)->get(route('onboarding.show', $this->onboarding))->assertOk();
    }

    public function test_note_is_logged_in_activity_log(): void
    {
        $task = $this->onboarding->tasks()->where('title', 'Tự đọc nội quy')->firstOrFail();

        $this->actingAs($this->staff)->put(route('onboarding-tasks.note', $task), ['note' => 'Đã xem qua'])->assertRedirect();

        $this->assertSame('Đã xem qua', $task->fresh()->note);
        $this->assertSame(1, Activity::where('description', 'noted_onboarding_task')->count());
    }

    public function test_note_is_rejected_when_onboarding_is_cancelled(): void
    {
        $task = $this->onboarding->tasks()->where('title', 'Tự đọc nội quy')->firstOrFail();
        app(OnboardingService::class)->cancel($this->onboarding, $this->hr, 'Không còn nhận việc');

        $this->actingAs($this->hr)->put(route('onboarding-tasks.note', $task), ['note' => 'Sau khi huỷ'])->assertSessionHas('error');

        $this->assertNotSame('Sau khi huỷ', $task->fresh()->note);
        $this->assertSame(0, Activity::where('description', 'noted_onboarding_task')->count());
    }
}
