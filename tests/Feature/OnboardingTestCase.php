<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\OnboardingTemplate;
use App\Models\Team;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Database\Seeders\OnboardingPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/** Nền chung cho test Hội nhập nhân sự mới. "Hôm nay" cố định = 2026-11-18. */
abstract class OnboardingTestCase extends TestCase
{
    use RefreshDatabase;

    protected Branch $branchA;

    protected Branch $branchB;

    protected Team $teamA;

    protected Team $teamB;

    protected User $admin;

    protected User $hr;

    protected User $manager;

    protected User $managerB;

    protected User $staff;

    protected User $otherStaff;

    protected Employee $hire;

    protected Employee $hireB;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Carbon::setTestNow('2026-11-18 09:00:00');
        $this->seed(HrFoundationPermissionsSeeder::class);
        $this->seed(OnboardingPermissionsSeeder::class);
        $this->branchA = Branch::create(['name' => 'Chi nhánh A', 'code' => 'BRA', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'Chi nhánh B', 'code' => 'BRB', 'is_active' => true]);
        $this->teamA = Team::create(['branch_id' => $this->branchA->id, 'name' => 'Team A', 'code' => 'TA', 'is_active' => true, 'is_office' => true]);
        $this->teamB = Team::create(['branch_id' => $this->branchB->id, 'name' => 'Team B', 'code' => 'TB', 'is_active' => true, 'is_office' => true]);
        $this->admin = $this->userWithRole('admin');
        $this->hr = $this->userWithRole('hr');
        $this->manager = $this->grantHrAccess($this->userWithRole('manager'));
        $this->emp(['user_id' => $this->manager->id]);
        $this->managerB = $this->grantHrAccess($this->userWithRole('manager'));
        $this->emp(['user_id' => $this->managerB->id, 'branch_id' => $this->branchB->id, 'team_id' => $this->teamB->id]);
        $this->staff = $this->userWithRole('staff');
        $this->hire = $this->emp(['user_id' => $this->staff->id, 'joined_at' => '2026-11-20']);
        $this->otherStaff = $this->userWithRole('staff');
        $this->emp(['user_id' => $this->otherStaff->id]);
        $this->hireB = $this->emp(['branch_id' => $this->branchB->id, 'team_id' => $this->teamB->id, 'joined_at' => '2026-11-20']);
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

    /** Mẫu gồm 5 việc: một việc cho mỗi vai trò chính và một mốc probation_end. */
    protected function template(array $o = []): OnboardingTemplate
    {
        $n = ++$this->seq;
        $template = OnboardingTemplate::create($o + ['code' => 'T'.$n, 'name' => 'Mẫu '.$n, 'is_active' => true, 'auto_start' => false, 'sort_order' => 0]);
        foreach ([
            ['pre_boarding', 'Báo các bên', 'hr', 'start', -2, true],
            ['day_one', 'Cấp thiết bị', 'it', 'start', 0, true],
            ['day_one', 'Đón người mới', 'buddy', 'start', 0, true],
            ['week_one', 'Tự đọc nội quy', 'self', 'start', 3, true],
            ['probation_end', 'Đánh giá thử việc', 'manager', 'probation_end', -3, true],
            ['official', 'Việc phụ không bắt buộc', 'hr', 'probation_end', 5, false],
        ] as $i => [$phase, $title, $role, $anchor, $offset, $required]) {
            $template->tasks()->create(['phase' => $phase, 'title' => $title, 'assignee_role' => $role, 'due_anchor' => $anchor, 'due_offset_days' => $offset,
                'is_required' => $required, 'sort_order' => ($i + 1) * 10]);
        }

        return $template->refresh();
    }

    /** Dữ liệu form bắt đầu hội nhập hợp lệ. */
    protected function startData(?Employee $e = null, ?OnboardingTemplate $t = null, array $o = []): array
    {
        return array_replace(['employee_id' => ($e ?? $this->hire)->id, 'template_id' => ($t ?? $this->template())->id, 'start_date' => '2026-11-20'], $o);
    }
}
