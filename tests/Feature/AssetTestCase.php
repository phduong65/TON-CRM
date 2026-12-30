<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Team;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\AssetPermissionsSeeder;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/** Nền chung cho test Thiết bị, tài sản. "Hôm nay" cố định = 2026-11-18. */
abstract class AssetTestCase extends TestCase
{
    use RefreshDatabase;

    protected Branch $branchA;

    protected Branch $branchB;

    protected Team $teamA;

    protected User $admin;

    protected User $hr;

    protected User $manager;

    protected User $staff;

    protected Employee $managerEmployee;

    protected AssetCategory $laptops;

    protected AssetCategory $software;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Carbon::setTestNow('2026-11-18 09:00:00');
        $this->seed(HrFoundationPermissionsSeeder::class);
        $this->seed(AssetPermissionsSeeder::class);
        $this->branchA = Branch::create(['name' => 'Chi nhánh A', 'code' => 'BRA', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'Chi nhánh B', 'code' => 'BRB', 'is_active' => true]);
        $this->teamA = Team::create(['branch_id' => $this->branchA->id, 'name' => 'Team A', 'code' => 'TA', 'is_active' => true, 'is_office' => true]);
        $this->admin = $this->userWithRole('admin');
        $this->hr = $this->userWithRole('hr');
        $this->staff = $this->userWithRole('staff');
        // Quản lý được tick riêng quyền xem tài sản, không có access-hr: khu vực Tài sản độc lập với Nhân sự.
        $this->manager = $this->userWithRole('manager');
        $this->manager->givePermissionTo('view-assets');
        $this->managerEmployee = $this->emp(['user_id' => $this->manager->id]);
        $this->laptops = AssetCategory::create(['name' => 'Máy tính', 'type' => 'physical', 'default_useful_life_months' => 36, 'is_active' => true]);
        $this->software = AssetCategory::create(['name' => 'Phần mềm', 'type' => 'digital', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    protected function emp(array $o = []): Employee
    {
        $n = ++$this->seq;

        return Employee::create($o + ['code' => 'NV'.$n, 'name' => 'Nhân viên '.$n, 'branch_id' => $this->branchA->id, 'team_id' => $this->teamA->id,
            'is_active' => true, 'employment_type' => 'full_time', 'is_office' => true, 'joined_at' => '2025-01-01']);
    }

    protected function asset(array $o = []): Asset
    {
        $n = ++$this->seq;

        return Asset::create($o + ['code' => 'TS'.$n, 'name' => 'Tài sản '.$n, 'asset_category_id' => $this->laptops->id, 'type' => 'physical',
            'branch_id' => $this->branchA->id, 'original_value' => 12000000, 'status' => 'stock']);
    }

    protected function digital(array $o = []): Asset
    {
        return $this->asset($o + ['asset_category_id' => $this->software->id, 'type' => 'digital', 'plan_name' => 'Team', 'seats' => 2, 'original_value' => 0]);
    }

    /** Dữ liệu form thêm tài sản hợp lệ. */
    protected function formData(array $o = []): array
    {
        return array_replace(['code' => 'NEW-1', 'name' => 'Laptop mới', 'asset_category_id' => $this->laptops->id, 'branch_id' => $this->branchA->id,
            'purchase_date' => '2026-01-10', 'original_value' => '24.000.000', 'useful_life_months' => 24, 'status' => 'stock'], $o);
    }
}
