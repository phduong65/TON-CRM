<?php

namespace Tests\Feature\Payroll;

use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\PayrollBranchSetting;
use App\Models\PayrollLine;
use App\Models\PayrollParameter;
use App\Models\PayrollPeriod;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\Team;
use App\Models\TimesheetConfirmation;
use App\Models\User;
use App\Services\Hr\Payroll\PayrollPeriodService;
use App\Services\Hr\Payroll\StaffingSheetService;
use Carbon\Carbon;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Database\Seeders\PayrollComponentSeeder;
use Database\Seeders\PayrollPermissionsSeeder;
use Database\Seeders\PayrollSettingsPermissionsSeeder;
use Database\Seeders\PayrollStaffingPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\Support\PayrollFixtures;
use Tests\TestCase;

/**
 * Nền cho test bảng lương (M6c). "Hôm nay" cố định 2026-12-05; kỳ lương thử là tháng 11/2026.
 * Tham số là số GIẢ LẬP của PayrollFixtures, không phải số pháp lý.
 */
abstract class PayrollTestCase extends TestCase
{
    use PayrollFixtures, RefreshDatabase;

    protected Branch $branchA;

    protected Branch $branchB;

    protected User $admin;

    protected User $hr;

    protected User $director;

    protected User $directorB;

    protected User $manager;

    protected User $staff;

    protected int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Carbon::setTestNow('2026-12-05 09:00:00');
        $this->seed(HrFoundationPermissionsSeeder::class);
        $this->seed(PayrollSettingsPermissionsSeeder::class);
        $this->seed(PayrollStaffingPermissionsSeeder::class);
        $this->seed(PayrollPermissionsSeeder::class);
        $this->seed(PayrollComponentSeeder::class);
        // Migration đã seed danh mục khoản lương bằng giờ thật (trước setTestNow) → đưa về giờ đóng băng để không bị coi là "đổi sau lần tính cuối".
        \Illuminate\Support\Facades\DB::table('payroll_components')->update(['updated_at' => Carbon::now()]);
        $this->branchA = Branch::create(['name' => 'Chi nhánh A', 'code' => 'BRA', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'Chi nhánh B', 'code' => 'BRB', 'is_active' => true]);
        $this->admin = $this->userWithRole('admin');
        $this->hr = $this->userWithRole('hr');
        $this->director = $this->userWithRole('director');
        $this->directorB = $this->userWithRole('director');
        $this->manager = $this->userWithRole('manager');
        $this->staff = $this->userWithRole('staff');
        $this->inBranch($this->director, $this->branchA);
        $this->inBranch($this->directorB, $this->branchB);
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

    protected function team(Branch $branch): Team
    {
        return Team::firstOrCreate(['branch_id' => $branch->id, 'code' => 'T'.$branch->id], ['name' => 'Bộ phận '.$branch->id, 'is_active' => true, 'is_office' => true]);
    }

    protected function emp(array $o = []): Employee
    {
        $n = ++$this->seq;
        $branchId = $o['branch_id'] ?? $this->branchA->id;

        return Employee::create($o + ['code' => 'NV'.str_pad((string) $n, 3, '0', STR_PAD_LEFT), 'name' => 'Nhân viên '.$n, 'branch_id' => $branchId,
            'team_id' => $this->team(Branch::find($branchId))->id, 'is_active' => true, 'employment_type' => 'full_time', 'is_office' => true, 'joined_at' => '2025-01-01']);
    }

    /** Nhân viên của người dùng đăng nhập, joined_at xa để không lọt vào cơ cấu tháng thử. */
    protected function inBranch(User $user, Branch $branch): Employee
    {
        return $this->emp(['user_id' => $user->id, 'branch_id' => $branch->id, 'joined_at' => '2099-01-01']);
    }

    protected function contract(Employee $e, array $o = []): EmployeeContract
    {
        return EmployeeContract::create($o + ['employee_id' => $e->id, 'number' => 'HD-'.(++$this->seq), 'type' => 'fixed_12', 'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31', 'base_salary' => 10000000, 'performance_salary' => 0, 'position_title' => 'Nhân viên', 'allowances' => []]);
    }

    /** Ghi bộ tham số giả lập vào DB (toàn hệ thống). */
    protected function seedParams(bool $verified = true, array $override = []): void
    {
        $values = $this->fakeParams($override) + [
            'insurance.exempt_contract_types' => ['collaborator'], 'pit.flat_contract_types' => ['collaborator'],
        ];
        foreach ($values as $key => $value) {
            PayrollParameter::firstOrCreate(['key' => $key, 'branch_key' => 0, 'effective_from' => '2026-01-01'], ['branch_id' => null, 'value' => $value, 'legal_basis' => 'Thử nghiệm',
                'verified_at' => $verified ? now() : null, 'verified_by' => $verified ? $this->admin->id : null]);
        }
    }

    protected function setting(Branch $branch, array $o = []): PayrollBranchSetting
    {
        return PayrollBranchSetting::updateOrCreate(['branch_id' => $branch->id], $o + ['wage_region' => 'I', 'standard_days_mode' => 'fixed', 'standard_days_fixed' => 26,
            'standard_hours_per_day' => 8, 'require_timesheet_confirmation' => false, 'require_separate_approver' => true, 'payslip_question_days' => 5]);
    }

    protected function shift(): Shift
    {
        return Shift::firstOrCreate(['code' => 'CA-T'], ['name' => 'Ca', 'start_time' => '08:00', 'end_time' => '17:00', 'break_minutes' => 60,
            'shift_type' => 'fulltime', 'standard_work_hours' => 8, 'work_mode' => 'onsite']);
    }

    /** Chấm công đủ công (1.0) cho các ngày (Y-m-d). */
    protected function work(Employee $e, array $dates): void
    {
        $shift = $this->shift();
        foreach ($dates as $date) {
            $day = Carbon::parse($date);
            $sch = ShiftSchedule::create(['employee_id' => $e->id, 'shift_id' => $shift->id, 'work_date' => $date, 'status' => 'scheduled', 'assignment_type' => 'rotation']);
            AttendanceLog::create(['employee_id' => $e->id, 'shift_schedule_id' => $sch->id, 'work_date' => $date,
                'check_in_at' => $day->copy()->setTime(8, 0), 'check_out_at' => $day->copy()->setTime(17, 0)]);
        }
    }

    /** 13 ngày làm việc trong tháng 11/2026 (thứ Hai đến thứ Sáu). */
    protected function thirteenDays(): array
    {
        return ['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06', '2026-11-09', '2026-11-10', '2026-11-11', '2026-11-12', '2026-11-13', '2026-11-16', '2026-11-17', '2026-11-18'];
    }

    protected function confirmTimesheet(Employee $e, string $month = '2026-11'): void
    {
        TimesheetConfirmation::create(['employee_id' => $e->id, 'month' => (int) substr($month, 5, 2), 'year' => (int) substr($month, 0, 4), 'status' => 'confirmed',
            'confirmed_by' => $this->admin->id, 'confirmed_at' => now(), 'is_proxy_confirmed' => true]);
    }

    /** Nhân viên + hợp đồng tốt (đủ điều kiện duyệt cơ cấu). */
    protected function goodEmployee(array $employee = [], array $contract = []): Employee
    {
        $e = $this->emp($employee);
        $this->contract($e, $contract);

        return $e;
    }

    /** Cơ cấu đã duyệt cho chi nhánh/tháng (dựng từ hợp đồng). */
    protected function approvedSheet(?Branch $branch = null, string $month = '2026-11')
    {
        $service = app(StaffingSheetService::class);
        $sheet = $service->create($branch ?? $this->branchA, Carbon::parse($month.'-01'), 'contracts', $this->admin);
        $service->approve($sheet, $this->admin);

        return $sheet->refresh();
    }

    protected function periods(): PayrollPeriodService
    {
        return app(PayrollPeriodService::class);
    }

    /** Một kỳ đã tạo (chưa tính) cho chi nhánh A tháng 11. */
    protected function makePeriod(?Branch $branch = null, string $month = '2026-11'): PayrollPeriod
    {
        return $this->periods()->create($branch ?? $this->branchA, Carbon::parse($month.'-01'), $this->admin);
    }

    /** Bộ dữ liệu đầy đủ: tham số, cài đặt, 1 nhân viên làm 13 ngày, cơ cấu đã duyệt, kỳ đã tạo và đã tính. */
    protected function calculatedPeriod(int $employees = 1, bool $verified = true, ?Branch $branch = null): PayrollPeriod
    {
        $branch ??= $this->branchA;
        $this->seedParams($verified);
        $this->setting($branch);
        for ($i = 0; $i < $employees; $i++) {
            $e = $this->goodEmployee(['branch_id' => $branch->id]);
            $this->work($e, $this->thirteenDays());
        }
        $this->approvedSheet($branch);
        $period = $this->makePeriod($branch);
        $this->periods()->calculate($period, $this->admin);

        return $period->refresh();
    }

    protected function firstLine(PayrollPeriod $period): PayrollLine
    {
        return $period->lines()->orderBy('id')->firstOrFail();
    }
}
