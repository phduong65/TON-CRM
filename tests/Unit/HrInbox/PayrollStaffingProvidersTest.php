<?php

namespace Tests\Unit\HrInbox;

use App\Models\Branch;
use App\Models\PayrollBranchSetting;
use App\Models\PayrollParameter;
use App\Models\PayrollStaffingLine;
use App\Models\PayrollStaffingSheet;
use App\Models\User;
use App\Services\Hr\Inbox\Providers\ContractChangedMidMonthProvider;
use App\Services\Hr\Inbox\Providers\InsuredBelowMinimumProvider;
use App\Services\Hr\Inbox\Providers\StaffingSheetPendingProvider;
use Database\Seeders\PayrollStaffingPermissionsSeeder;

/** 3 provider cơ cấu nhân sự (M6b): ra việc đúng, không ra khi đã xử lý/đủ, không thấy khi thiếu quyền. Hôm nay = 2026-11-18. */
class PayrollStaffingProvidersTest extends InboxTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PayrollStaffingPermissionsSeeder::class);
    }

    private function sheet(array $o = []): PayrollStaffingSheet
    {
        return PayrollStaffingSheet::create($o + ['branch_id' => $this->branch->id, 'period_start' => '2026-11-01', 'status' => 'draft', 'source' => 'contracts']);
    }

    private function line(PayrollStaffingSheet $sheet, array $o = []): PayrollStaffingLine
    {
        $e = $this->emp();

        return PayrollStaffingLine::create($o + ['sheet_id' => $sheet->id, 'employee_id' => $e->id, 'base_salary' => 9000000, 'insured_salary' => 9000000, 'is_insured' => true]);
    }

    private function staff(): User
    {
        $user = User::factory()->create();
        $user->assignRole('staff');
        $this->emp(['user_id' => $user->id]);

        return $user;
    }

    private function minimumWage(int $amount = 4000000): void
    {
        PayrollBranchSetting::create(['branch_id' => $this->branch->id, 'wage_region' => 'I']);
        PayrollParameter::create(['key' => 'region.minimum_wage', 'branch_id' => null, 'value' => ['I' => $amount, 'II' => $amount, 'III' => $amount, 'IV' => $amount],
            'effective_from' => '2026-01-01', 'legal_basis' => 'Thử nghiệm']);
    }

    // ---------------------------------------------------------------- StaffingSheetPendingProvider

    public function test_pending_overdue_draft_is_urgent_and_upcoming_is_action(): void
    {
        $this->emp();
        $this->sheet(['due_on' => '2026-11-10']);
        $nextMonth = $this->sheet(['period_start' => '2026-12-01', 'due_on' => '2026-11-22']);

        $tasks = $this->run_(StaffingSheetPendingProvider::class)->keyBy('key');

        $this->assertCount(2, $tasks);
        $this->assertSame('urgent', $tasks["staffing_pending:{$this->branch->id}:2026-11"]->severity);
        $this->assertSame('action', $tasks["staffing_pending:{$this->branch->id}:2026-12"]->severity);
        $this->assertSame('staffing_sheet_pending', $tasks["staffing_pending:{$this->branch->id}:2026-11"]->type);
        $this->assertSame('payroll', (new StaffingSheetPendingProvider)->category());
        $this->assertStringContainsString(route('payroll-staffing.show', $nextMonth), (string) $tasks["staffing_pending:{$this->branch->id}:2026-12"]->actionUrl);
    }

    public function test_pending_uses_branch_due_day_when_sheet_is_missing(): void
    {
        $this->emp();
        PayrollBranchSetting::create(['branch_id' => $this->branch->id, 'wage_region' => 'I', 'staffing_due_day' => 20]);

        $tasks = $this->run_(StaffingSheetPendingProvider::class);

        $this->assertSame(["staffing_pending:{$this->branch->id}:2026-11"], $tasks->pluck('key')->all());
        $this->assertSame('action', $tasks->first()->severity);
        $this->assertStringContainsString(route('payroll-staffing.index', ['branch' => $this->branch->id]), (string) $tasks->first()->actionUrl);
    }

    public function test_pending_is_silent_when_approved_far_from_due_or_without_due_date(): void
    {
        $this->sheet(['status' => 'approved', 'due_on' => '2026-11-10']);
        $this->sheet(['period_start' => '2026-12-01', 'due_on' => '2026-12-20']);
        $this->assertCount(0, $this->run_(StaffingSheetPendingProvider::class));

        PayrollStaffingSheet::query()->delete();
        $this->emp();
        $this->assertCount(0, $this->run_(StaffingSheetPendingProvider::class), 'Chưa có hạn chốt thì không nhắc');
    }

    public function test_pending_is_hidden_without_permission(): void
    {
        $this->emp();
        $this->sheet(['due_on' => '2026-11-10']);

        $this->assertCount(0, $this->run_(StaffingSheetPendingProvider::class, [], $this->staff()));
    }

    // ---------------------------------------------------------------- InsuredBelowMinimumProvider

    public function test_insured_below_minimum_reports_count_of_lines_under_regional_minimum(): void
    {
        $this->minimumWage(4000000);
        $sheet = $this->sheet();
        $this->line($sheet, ['insured_salary' => 3000000]);
        $this->line($sheet, ['insured_salary' => 3500000]);
        $this->line($sheet, ['insured_salary' => 4000000]);

        $tasks = $this->run_(InsuredBelowMinimumProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame("insured_below_min:{$sheet->id}:2", $tasks->first()->key);
        $this->assertSame('urgent', $tasks->first()->severity);
        $this->assertSame('insured_below_minimum', $tasks->first()->type);
        $this->assertDoesNotMatchRegularExpression('/\d[.,]\d{3}/', $tasks->first()->description);
    }

    public function test_insured_below_minimum_ignores_uninsured_lines_other_months_and_missing_parameters(): void
    {
        $this->minimumWage(4000000);
        $sheet = $this->sheet();
        $this->line($sheet, ['insured_salary' => 1000000, 'is_insured' => false]);
        $this->line($sheet, ['insured_salary' => 5000000]);
        $dec = $this->sheet(['period_start' => '2026-12-01']);
        $this->line($dec, ['insured_salary' => 1000000]);
        $this->assertCount(0, $this->run_(InsuredBelowMinimumProvider::class));

        PayrollParameter::query()->delete();
        $this->line($sheet, ['insured_salary' => 1000000]);
        $this->assertCount(0, $this->run_(InsuredBelowMinimumProvider::class), 'Thiếu tham số lương tối thiểu thì không kết luận');
    }

    public function test_insured_below_minimum_is_hidden_without_permission(): void
    {
        $this->minimumWage(4000000);
        $this->line($this->sheet(), ['insured_salary' => 1000000]);

        $this->assertCount(0, $this->run_(InsuredBelowMinimumProvider::class, [], $this->staff()));
    }

    // ---------------------------------------------------------------- ContractChangedMidMonthProvider

    public function test_contract_changed_is_disabled_by_default_and_reports_flagged_lines(): void
    {
        $this->assertFalse((new ContractChangedMidMonthProvider)->defaults()['enabled']);
        $sheet = $this->sheet();
        $this->line($sheet, ['warnings' => ['contract_changed_mid_month']]);
        $this->line($sheet, ['warnings' => ['contract_changed_mid_month', 'unmapped_allowance:X']]);
        $this->line($sheet, ['warnings' => ['unmapped_allowance:Y']]);

        $tasks = $this->run_(ContractChangedMidMonthProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame("contract_changed:{$sheet->id}", $tasks->first()->key);
        $this->assertSame('watch', $tasks->first()->severity);
        $this->assertStringContainsString('2 nhân viên', $tasks->first()->title);
    }

    public function test_contract_changed_is_silent_when_no_flag_or_sheet_already_approved(): void
    {
        $sheet = $this->sheet();
        $this->line($sheet, ['warnings' => ['unmapped_allowance:Y']]);
        $this->assertCount(0, $this->run_(ContractChangedMidMonthProvider::class));

        $approved = $this->sheet(['branch_id' => Branch::create(['name' => 'B2', 'code' => 'B2', 'is_active' => true])->id, 'status' => 'approved']);
        $this->line($approved, ['warnings' => ['contract_changed_mid_month']]);
        $this->assertCount(0, $this->run_(ContractChangedMidMonthProvider::class));
    }

    public function test_contract_changed_is_hidden_without_permission(): void
    {
        $this->line($this->sheet(), ['warnings' => ['contract_changed_mid_month']]);

        $this->assertCount(0, $this->run_(ContractChangedMidMonthProvider::class, [], $this->staff()));
    }
}
