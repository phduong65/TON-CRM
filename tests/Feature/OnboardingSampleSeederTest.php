<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Onboarding;
use App\Models\OnboardingTask;
use App\Models\OnboardingTemplate;
use Database\Seeders\AssetPermissionsSeeder;
use Database\Seeders\HrDotASampleSeeder;
use Database\Seeders\HrDotBSampleSeeder;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Database\Seeders\OnboardingPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/** Phần M9 của seeder mẫu Đợt B: chạy được trên SQLite, idempotent, đủ các tình huống. */
class OnboardingSampleSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_onboarding_scenarios_and_is_idempotent(): void
    {
        Bus::fake();
        $this->seed(HrFoundationPermissionsSeeder::class);
        $this->seed(AssetPermissionsSeeder::class);
        $this->seed(OnboardingPermissionsSeeder::class);
        $this->seed(HrDotASampleSeeder::class);

        $this->seed(HrDotBSampleSeeder::class);
        $counts = fn () => [OnboardingTemplate::count(), Onboarding::count(), OnboardingTask::count(), OnboardingTask::whereNotNull('done_at')->count()];
        $first = $counts();

        $this->assertSame(2, $first[0]);
        $this->assertSame(3, $first[1]);
        $this->assertGreaterThan(0, $first[3]);
        $byCode = fn (string $code) => Onboarding::where('employee_id', Employee::where('code', $code)->value('id'))->firstOrFail();

        $newHire = $byCode('DA-MK03');
        $this->assertSame(1, $newHire->done_tasks);
        $this->assertGreaterThanOrEqual(5, OnboardingTask::where('onboarding_id', $newHire->id)->whereNull('done_at')->where('due_date', '<', today()->toDateString())->count());
        $almost = $byCode('DA-PK02');
        $this->assertSame('active', $almost->status);
        $this->assertGreaterThanOrEqual(70, $almost->progressPercent());
        $this->assertSame(0, Onboarding::where('employee_id', Employee::where('code', 'DA-PK03')->value('id'))->count()); // chưa có hội nhập
        foreach (Onboarding::all() as $o) {
            $this->assertSame($o->tasks()->count(), $o->total_tasks);
            $this->assertSame($o->tasks()->whereNotNull('done_at')->count(), $o->done_tasks);
        }

        $this->seed(HrDotBSampleSeeder::class);
        $this->assertSame($first, $counts());
    }
}
