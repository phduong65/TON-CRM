<?php

namespace Tests\Feature\Insurance;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\InsuranceMonthlyLine;
use App\Models\PayrollParameter;
use App\Models\PayrollPeriod;
use App\Models\PayrollStaffingSheet;
use App\Models\User;
use Database\Seeders\InsurancePermissionsSeeder;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Payroll\PayrollTestCase;

/** Nền test BHXH (M7). Hôm nay = 2026-12-05; kỳ lương thử là 11/2026 của chi nhánh A. Tham số là số GIẢ LẬP. */
abstract class InsuranceTestCase extends PayrollTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InsurancePermissionsSeeder::class);
        // Vai trò admin/hr/director đã có trước khi quyền M7 được seed vào DB test: nạp lại cho các user dựng ở setUp cha.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Kỳ 11/2026 đã tính và CHỐT (sự kiện dựng danh sách BHXH chạy). */
    protected function lockedPeriod(int $employees = 2, ?Branch $branch = null): PayrollPeriod
    {
        $period = $this->calculatedPeriod($employees, true, $branch);
        $this->periods()->lock($period, $this->admin);

        return $period->refresh();
    }

    protected function tolerance(int $value = 1000): void
    {
        PayrollParameter::firstOrCreate(['key' => 'insurance.c12_tolerance', 'branch_key' => 0, 'effective_from' => '2026-01-01'],
            ['branch_id' => null, 'value' => $value, 'legal_basis' => 'Thử nghiệm', 'verified_at' => now(), 'verified_by' => $this->admin->id]);
    }

    /** Kỳ đã chốt của tháng $month với các dòng bảo hiểm dựng tay: [employee_id => [is_insured, insured_salary]]. */
    protected function manualPeriod(Branch $branch, string $month, array $rows): PayrollPeriod
    {
        $sheet = PayrollStaffingSheet::firstOrCreate(['branch_id' => $branch->id, 'period_start' => $month.'-01'], ['status' => 'approved', 'source' => 'manual']);
        $period = PayrollPeriod::firstOrCreate(['branch_id' => $branch->id, 'period_start' => $month.'-01'],
            ['period_end' => date('Y-m-t', strtotime($month.'-01')), 'staffing_sheet_id' => $sheet->id, 'status' => 'approved']);
        foreach ($rows as $employeeId => [$insured, $salary]) {
            $this->line($period, (int) $employeeId, (bool) $insured, (int) $salary);
        }

        return $period;
    }

    protected function line(PayrollPeriod $period, int $employeeId, bool $insured, int $salary): InsuranceMonthlyLine
    {
        return InsuranceMonthlyLine::query()->create(['period_id' => $period->id, 'employee_id' => $employeeId, 'branch_id' => $period->branch_id,
            'period_start' => $period->period_start->toDateString(), 'insured_salary' => $insured ? $salary : 0, 'is_insured' => $insured,
            'skip_reason' => $insured ? null : 'not_insured', 'total' => $insured ? 1000 : 0]);
    }

    /** User có quyền riêng (không qua vai trò) và phạm vi toàn hệ thống. */
    protected function userWith(array $permissions, bool $allBranches = true): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(array_merge($permissions, $allBranches ? ['manage-hr-all-branches'] : ['view-hr-team']));
        $this->grantHrAccess($user);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    protected function employeeIn(Branch $branch): Employee
    {
        return $this->emp(['branch_id' => $branch->id]);
    }
}
