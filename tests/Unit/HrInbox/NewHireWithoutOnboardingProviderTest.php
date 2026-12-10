<?php

namespace Tests\Unit\HrInbox;

use App\Models\Onboarding;
use App\Models\OnboardingTemplate;
use App\Services\Hr\Inbox\HrInboxService;
use App\Services\Hr\Inbox\Providers\NewHireWithoutOnboardingProvider;

class NewHireWithoutOnboardingProviderTest extends InboxTestCase
{
    private function template(bool $active = true): OnboardingTemplate
    {
        return OnboardingTemplate::create(['code' => 'T'.OnboardingTemplate::withTrashed()->count(), 'name' => 'Mẫu', 'is_active' => $active]);
    }

    public function test_reports_recent_new_hire_without_onboarding(): void
    {
        $this->template();
        $recent = $this->emp(['joined_at' => '2026-11-10']);
        $future = $this->emp(['joined_at' => '2026-11-25']);   // sắp vào làm vẫn tính
        $edge = $this->emp(['joined_at' => '2026-10-19']);     // đúng 30 ngày trước
        $this->emp(['joined_at' => '2026-10-18']);             // quá 30 ngày
        $this->emp(['joined_at' => '2026-11-10', 'is_active' => false, 'resigned_on' => '2026-11-12']);

        $tasks = $this->run_(NewHireWithoutOnboardingProvider::class);

        $this->assertEqualsCanonicalizing([$recent->id, $future->id, $edge->id], $tasks->pluck('employeeId')->all());
        $first = $tasks->firstWhere('employeeId', $recent->id);
        $this->assertSame("onboarding_missing:{$recent->id}", $first->key);
        $this->assertSame('new_hire_without_onboarding', $first->type);
        $this->assertSame('action', $first->severity);
        $this->assertSame('start-onboarding', $first->actionPermission);
        $this->assertSame('2026-11-10', $first->dueDate->toDateString());
    }

    public function test_silent_when_no_template_is_enabled(): void
    {
        $this->emp(['joined_at' => '2026-11-10']);
        $this->assertCount(0, $this->run_(NewHireWithoutOnboardingProvider::class));

        $this->template(false);
        $this->assertCount(0, $this->run_(NewHireWithoutOnboardingProvider::class));
    }

    public function test_employee_with_active_or_completed_onboarding_is_skipped_but_cancelled_counts_as_missing(): void
    {
        $this->template();
        $active = $this->emp(['joined_at' => '2026-11-10']);
        $done = $this->emp(['joined_at' => '2026-11-10']);
        $cancelled = $this->emp(['joined_at' => '2026-11-10']);
        foreach ([[$active, 'active'], [$done, 'completed'], [$cancelled, 'cancelled']] as [$e, $status]) {
            Onboarding::create(['employee_id' => $e->id, 'template_name' => 'Mẫu', 'start_date' => '2026-11-10', 'status' => $status]);
        }

        $this->assertSame([$cancelled->id], $this->run_(NewHireWithoutOnboardingProvider::class)->pluck('employeeId')->all());
    }

    public function test_days_param_changes_window(): void
    {
        $this->template();
        $this->emp(['joined_at' => '2026-10-01']);

        $this->assertCount(0, $this->run_(NewHireWithoutOnboardingProvider::class));
        $this->assertCount(1, $this->run_(NewHireWithoutOnboardingProvider::class, ['days' => 60]));
    }

    public function test_provider_is_registered_and_enabled_by_default(): void
    {
        $service = new HrInboxService;

        $this->assertArrayHasKey('new_hire_without_onboarding', $service->providers());
        $this->assertTrue($service->effective($service->providers()['new_hire_without_onboarding'])['enabled']);
        $this->assertSame('onboarding', $service->providers()['new_hire_without_onboarding']->category());
        $this->assertSame('new_hire_without_onboarding', HrInboxService::KEY_PREFIXES['onboarding_missing']);
    }
}
