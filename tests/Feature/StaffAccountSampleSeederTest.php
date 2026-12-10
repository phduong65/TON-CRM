<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\TeamLeaveApprover;
use App\Models\User;
use App\Services\Hr\Accounts\StaffAccountService;
use Database\Seeders\AssetPermissionsSeeder;
use Database\Seeders\HrDotASampleSeeder;
use Database\Seeders\HrDotBSampleSeeder;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Database\Seeders\OnboardingPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/** Phần M13 của seeder mẫu Đợt B: đủ tình huống để thử, chạy được trên SQLite và idempotent. */
class StaffAccountSampleSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_account_scenarios_and_is_idempotent(): void
    {
        Bus::fake();
        $this->seed(HrFoundationPermissionsSeeder::class);
        $this->seed(AssetPermissionsSeeder::class);
        $this->seed(OnboardingPermissionsSeeder::class);
        $this->seed(HrDotASampleSeeder::class);
        $this->seed(HrDotBSampleSeeder::class);

        $service = app(StaffAccountService::class);
        $state = fn (string $code) => $service->statusOf(Employee::where('code', $code)->with('user')->firstOrFail());
        $snapshot = fn () => [User::count(), TeamLeaveApprover::count(), Employee::whereNotNull('user_id')->count()];
        $first = $snapshot();

        foreach (['DA-KT02', 'DA-MK02', 'DA-LT01', 'DA-DT02'] as $code) {
            $this->assertSame('none', $state($code), $code);
            $this->assertNotEmpty(Employee::where('code', $code)->value('email'));
        }
        $this->assertSame('invited', $state('DA-VP02'));
        $this->assertSame('resigned_open', $state('DA-DT05'));

        $leader = User::where('email', 'da.kt01@pcrm.test')->firstOrFail();
        $this->assertTrue($leader->can('approve-team-requests'));
        $this->assertSame(1, TeamLeaveApprover::where('user_id', $leader->id)->count());

        $this->seed(HrDotBSampleSeeder::class);
        $this->assertSame($first, $snapshot());
    }
}
