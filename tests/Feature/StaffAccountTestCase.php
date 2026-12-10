<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\StaffRequest;
use App\Models\Team;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Database\Seeders\LeaveSwapPermissionsSeeder;
use Database\Seeders\StaffAccountPermissionsSeeder;
use Database\Seeders\StaffRequestsPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Nền chung cho test M13 (cấp tài khoản + người duyệt theo đội). "Hôm nay" cố định = 2026-11-18. */
abstract class StaffAccountTestCase extends TestCase
{
    use RefreshDatabase;

    protected Branch $branchA;

    protected Branch $branchB;

    protected Team $teamA;

    protected Team $teamB;

    protected User $admin;

    protected User $hr;

    protected User $manager;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 09:00:00');
        $this->seed(HrFoundationPermissionsSeeder::class);
        $this->seed(LeaveSwapPermissionsSeeder::class);
        $this->seed(StaffRequestsPermissionsSeeder::class);
        $this->seed(StaffAccountPermissionsSeeder::class);
        $this->branchA = Branch::create(['name' => 'Chi nhánh A', 'code' => 'BRA', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'Chi nhánh B', 'code' => 'BRB', 'is_active' => true]);
        $this->teamA = Team::create(['branch_id' => $this->branchA->id, 'name' => 'Team A', 'code' => 'TA', 'is_active' => true, 'is_office' => true]);
        $this->teamB = Team::create(['branch_id' => $this->branchA->id, 'name' => 'Team B', 'code' => 'TB', 'is_active' => true, 'is_office' => true]);
        $this->admin = $this->userWithRole('admin');
        $this->hr = $this->userWithRole('hr');
        $this->manager = $this->userWithRole('manager');
        $this->emp(['user_id' => $this->manager->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function userWithRole(string $role, array $o = []): User
    {
        $user = User::factory()->create($o);
        $user->assignRole($role);

        return $user;
    }

    protected function emp(array $o = []): Employee
    {
        $n = ++$this->seq;

        return Employee::create($o + ['code' => 'NV'.$n, 'name' => 'Nhân viên '.$n, 'email' => 'nv'.$n.'@example.test', 'branch_id' => $this->branchA->id, 'team_id' => $this->teamA->id,
            'is_active' => true, 'employment_type' => 'full_time', 'is_office' => true, 'joined_at' => '2025-01-01']);
    }

    /** Nhân viên ở chi nhánh khác (ngoài phạm vi của quản lý chi nhánh A). */
    protected function outsider(): Employee
    {
        $branch = Branch::create(['name' => 'Chi nhánh Z', 'code' => 'BRZ', 'is_active' => true]);
        $team = Team::create(['branch_id' => $branch->id, 'name' => 'Team Z', 'code' => 'TZ', 'is_active' => true, 'is_office' => true]);

        return Employee::create(['code' => 'ZZ99', 'name' => 'Người ngoài phạm vi', 'email' => 'zz99@example.test', 'branch_id' => $branch->id, 'team_id' => $team->id,
            'is_active' => true, 'employment_type' => 'full_time', 'is_office' => true, 'joined_at' => '2025-01-01']);
    }

    protected function permission(string $name): Permission
    {
        return Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }

    protected function leaveFor(Employee $e, array $o = []): LeaveRequest
    {
        $n = ++$this->seq;

        return LeaveRequest::create($o + ['code' => 'LR-T'.$n, 'employee_id' => $e->id, 'date_from' => '2026-11-25', 'date_to' => '2026-11-25',
            'type' => 'unpaid', 'reason' => 'Việc riêng', 'status' => 'pending']);
    }

    protected function staffRequestFor(Employee $e, array $o = []): StaffRequest
    {
        $n = ++$this->seq;

        return StaffRequest::create($o + ['code' => 'SR-T'.$n, 'employee_id' => $e->id, 'type' => 'business_trip', 'work_date' => '2026-11-25',
            'payload' => ['from_time' => '08:00', 'to_time' => '10:00', 'location' => 'Đối tác'], 'reason' => 'Gặp khách', 'status' => 'pending']);
    }
}
