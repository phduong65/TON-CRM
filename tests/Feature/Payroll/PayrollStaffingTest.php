<?php

namespace Tests\Feature\Payroll;

use App\Exports\PayrollStaffingExport;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\EmployeeProfile;
use App\Models\PayrollBranchSetting;
use App\Models\PayrollParameter;
use App\Models\PayrollStaffingLine;
use App\Models\PayrollStaffingSheet;
use App\Models\Team;
use App\Models\User;
use App\Services\Hr\Payroll\StaffingSheetService;
use Carbon\Carbon;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Database\Seeders\PayrollParameterDefaultsSeeder;
use Database\Seeders\PayrollSettingsPermissionsSeeder;
use Database\Seeders\PayrollStaffingPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class PayrollStaffingTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;

    private Branch $branchB;

    private User $admin;

    private User $hr;

    private User $director;

    private User $directorB;

    private User $manager;

    private User $staff;

    private User $teamLeader;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Carbon::setTestNow('2026-11-18 09:00:00');
        $this->seed(HrFoundationPermissionsSeeder::class);
        $this->seed(PayrollSettingsPermissionsSeeder::class);
        $this->seed(PayrollStaffingPermissionsSeeder::class);
        $this->branchA = Branch::create(['name' => 'Chi nhánh A', 'code' => 'BRA', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'Chi nhánh B', 'code' => 'BRB', 'is_active' => true]);
        $this->admin = $this->userWithRole('admin');
        $this->hr = $this->userWithRole('hr');
        $this->director = $this->userWithRole('director');
        $this->directorB = $this->userWithRole('director');
        $this->manager = $this->userWithRole('manager');
        $this->staff = $this->userWithRole('staff');
        $this->teamLeader = $this->userWithRole('team_leader');
        $this->inBranch($this->director, $this->branchA);
        $this->inBranch($this->directorB, $this->branchB);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ------------------------------------------------------------------ helpers

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function team(Branch $branch): Team
    {
        return Team::firstOrCreate(['branch_id' => $branch->id, 'code' => 'T'.$branch->id], ['name' => 'Bộ phận '.$branch->id, 'is_active' => true, 'is_office' => true]);
    }

    private function inBranch(User $user, Branch $branch): Employee
    {
        // joined_at xa trong tương lai: người dùng đăng nhập không lọt vào cơ cấu tháng của test.
        return $this->emp(['user_id' => $user->id, 'branch_id' => $branch->id, 'joined_at' => '2099-01-01']);
    }

    private function emp(array $o = []): Employee
    {
        $n = ++$this->seq;
        $branchId = $o['branch_id'] ?? $this->branchA->id;
        $team = $this->team(Branch::find($branchId));

        return Employee::create($o + ['code' => 'NV'.str_pad((string) $n, 3, '0', STR_PAD_LEFT), 'name' => 'Nhân viên '.$n, 'branch_id' => $branchId, 'team_id' => $team->id,
            'is_active' => true, 'employment_type' => 'full_time', 'is_office' => true, 'joined_at' => '2025-01-01']);
    }

    private function contract(Employee $e, array $o = []): EmployeeContract
    {
        return EmployeeContract::create($o + ['employee_id' => $e->id, 'number' => 'HD-'.(++$this->seq), 'type' => 'fixed_12', 'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31', 'base_salary' => 9000000, 'performance_salary' => 1000000, 'position_title' => 'Nhân viên', 'allowances' => []]);
    }

    private function params(): void
    {
        $this->seed(PayrollParameterDefaultsSeeder::class);
    }

    private function setting(Branch $branch, array $o = []): PayrollBranchSetting
    {
        return PayrollBranchSetting::create($o + ['branch_id' => $branch->id, 'wage_region' => 'I', 'standard_days_mode' => 'fixed', 'standard_days_fixed' => 26,
            'standard_hours_per_day' => 8, 'staffing_due_day' => null]);
    }

    private function service(): StaffingSheetService
    {
        return app(StaffingSheetService::class);
    }

    private function makeSheet(?Branch $branch = null, string $month = '2026-11', string $source = 'contracts'): PayrollStaffingSheet
    {
        return $this->service()->create($branch ?? $this->branchA, Carbon::parse($month.'-01'), $source, $this->admin);
    }

    /** Nhân viên có hợp đồng tốt (đủ điều kiện duyệt). */
    private function goodEmployee(array $employee = [], array $contract = []): Employee
    {
        $e = $this->emp($employee);
        $this->contract($e, $contract);

        return $e;
    }

    private function line(PayrollStaffingSheet $sheet, Employee $e): PayrollStaffingLine
    {
        return PayrollStaffingLine::where('sheet_id', $sheet->id)->where('employee_id', $e->id)->firstOrFail();
    }

    private function logCount(string $event): int
    {
        return Activity::where('log_name', 'payroll')->where('description', $event)->count();
    }

    /** @return array<int, array{0: string, 1: string}> */
    private function routes(PayrollStaffingSheet $sheet, PayrollStaffingLine $line): array
    {
        return [
            ['get', route('payroll-staffing.index')], ['post', route('payroll-staffing.store')],
            ['get', route('payroll-staffing.show', $sheet)], ['post', route('payroll-staffing.sync', $sheet)],
            ['post', route('payroll-staffing.approve', $sheet)], ['post', route('payroll-staffing.reopen', $sheet)],
            ['get', route('payroll-staffing.export', $sheet)], ['delete', route('payroll-staffing.destroy', $sheet)],
            ['post', route('payroll-staffing-lines.store', $sheet)], ['put', route('payroll-staffing-lines.update', $line)],
            ['delete', route('payroll-staffing-lines.destroy', $line)],
        ];
    }

    private function lineForm(array $o = []): array
    {
        return $o + ['pay_basis' => 'monthly', 'base_salary' => '9000000', 'performance_salary' => '0', 'insured_salary' => '9000000', 'is_insured' => '1',
            'pit_method' => 'progressive', 'dependents_count' => '0', '_modal' => 'edit-staffing-line'];
    }

    // ------------------------------------------------------------------ dựng từ hợp đồng

    public function test_create_from_contracts_maps_allowances_by_calc_type_and_flags_unknown_names(): void
    {
        $this->params();
        $this->setting($this->branchA);
        $e = $this->goodEmployee([], ['allowances' => [
            ['name' => 'Ăn ca', 'amount' => 30000, 'unit' => 'workday', 'insured' => false, 'prorated' => true],
            ['name' => 'Điện thoại', 'amount' => 300000, 'unit' => 'monthly', 'insured' => false, 'prorated' => true],
            ['name' => 'Phụ cấp chức vụ', 'amount' => 500000, 'unit' => 'monthly', 'insured' => true, 'prorated' => false],
            ['name' => 'Trợ cấp lạ', 'amount' => 200000, 'unit' => 'monthly', 'insured' => false, 'prorated' => false],
            ['name' => 'Xăng xe, đi lại', 'amount' => 0, 'unit' => 'monthly', 'insured' => false, 'prorated' => true],
        ]]);

        $sheet = $this->makeSheet();
        $line = $this->line($sheet, $e);
        $byCode = collect($line->allowances)->keyBy('code');

        $this->assertSame('per_workday', $byCode['meal']['calc_type']);
        $this->assertSame(30000, $byCode['meal']['amount']);
        $this->assertSame('prorated', $byCode['phone']['calc_type']);
        $this->assertSame('fixed_monthly', $byCode['position_allowance']['calc_type']);
        $this->assertTrue($byCode['position_allowance']['counts_for_insurance']);
        $this->assertSame('other_taxable', $byCode['other_taxable']['code']);
        $this->assertTrue($byCode['other_taxable']['is_taxable']);
        $this->assertFalse($byCode->has('transport'), 'Khoản số tiền 0 không đưa vào cơ cấu');
        $this->assertContains('unmapped_allowance:Trợ cấp lạ', $line->warnings);
        $this->assertSame('9500000.00', $line->insured_salary);
        $this->assertSame('9000000.00', $line->base_salary);
        $this->assertSame($e->contracts()->first()->id, $line->contract_id);
        $this->assertSame('draft', $sheet->status);
        $this->assertSame(1, $this->logCount('created_payroll_staffing_sheet'));
    }

    public function test_estimates_use_resolved_parameters_and_branch_settings(): void
    {
        $this->params();
        $this->setting($this->branchA);
        $e = $this->goodEmployee([], ['allowances' => [
            ['name' => 'Ăn ca', 'amount' => 30000, 'unit' => 'workday', 'insured' => false, 'prorated' => true],
            ['name' => 'Điện thoại', 'amount' => 300000, 'unit' => 'monthly', 'insured' => false, 'prorated' => true],
            ['name' => 'Phụ cấp chức vụ', 'amount' => 500000, 'unit' => 'monthly', 'insured' => true, 'prorated' => false],
            ['name' => 'Trợ cấp lạ', 'amount' => 200000, 'unit' => 'monthly', 'insured' => false, 'prorated' => false],
        ]]);

        $line = $this->line($this->makeSheet(), $e);

        // 9.000.000 + 1.000.000 + 30.000 x 26 + 300.000 + 500.000 + 200.000
        $this->assertSame('11780000.00', $line->estimated_gross);
        // Lương đóng 9.500.000: doanh nghiệp đóng 20,5% + 1% (thất nghiệp) + 2% công đoàn theo tham số mẫu.
        $this->assertSame('14012500.00', $line->estimated_employer_cost);
        $this->assertSame([], array_values(array_filter($line->warnings, fn ($w) => str_starts_with($w, 'missing_parameter'))));
    }

    public function test_contract_probation_defaults_to_uninsured_and_collaborator_to_flat_pit(): void
    {
        foreach (['insurance.exempt_contract_types' => ['probation'], 'pit.flat_contract_types' => ['collaborator']] as $key => $value) {
            PayrollParameter::create(['key' => $key, 'branch_id' => null, 'value' => $value, 'effective_from' => '2026-01-01', 'legal_basis' => 'Thử nghiệm']);
        }
        $probation = $this->goodEmployee([], ['type' => 'probation']);
        $collab = $this->goodEmployee([], ['type' => 'collaborator']);
        $normal = $this->goodEmployee();

        $sheet = $this->makeSheet();

        $p = $this->line($sheet, $probation);
        $this->assertFalse($p->is_insured);
        $this->assertSame('contract_type_exempt', $p->insurance_exempt_reason);
        $this->assertSame('progressive', $p->pit_method);
        $c = $this->line($sheet, $collab);
        $this->assertSame('flat', $c->pit_method);
        $this->assertTrue($c->is_insured);
        $n = $this->line($sheet, $normal);
        $this->assertTrue($n->is_insured);
        $this->assertSame('progressive', $n->pit_method);
    }

    public function test_eligibility_includes_employee_resigned_mid_month_and_excludes_future_joiner_and_earlier_resignee(): void
    {
        $resignedMid = $this->goodEmployee(['is_active' => false, 'resigned_on' => '2026-11-10']);
        $joinsLater = $this->goodEmployee(['joined_at' => '2026-12-01']);
        $resignedEarlier = $this->goodEmployee(['is_active' => false, 'resigned_on' => '2026-10-20']);
        $active = $this->goodEmployee();
        $otherBranch = $this->goodEmployee(['branch_id' => $this->branchB->id]);
        $trashedWithContract = $this->goodEmployee(['is_active' => false, 'resigned_on' => null]);
        $trashedWithContract->delete();

        $sheet = $this->makeSheet();
        $ids = $sheet->lines()->pluck('employee_id')->all();

        $this->assertContains($resignedMid->id, $ids);
        $this->assertContains($active->id, $ids);
        $this->assertNotContains($joinsLater->id, $ids);
        $this->assertNotContains($resignedEarlier->id, $ids);
        $this->assertNotContains($otherBranch->id, $ids);
        $this->assertContains($trashedWithContract->id, $ids, 'Bản xoá mềm còn hợp đồng trong tháng vẫn được tính');
    }

    public function test_multiple_contracts_in_month_pick_the_one_effective_at_month_end_and_warn(): void
    {
        $e = $this->emp();
        $this->contract($e, ['starts_on' => '2026-01-01', 'ends_on' => '2026-11-14', 'base_salary' => 7000000]);
        $second = $this->contract($e, ['starts_on' => '2026-11-15', 'ends_on' => '2027-11-14', 'base_salary' => 8000000]);

        $line = $this->line($this->makeSheet(), $e);

        $this->assertSame($second->id, $line->contract_id);
        $this->assertSame('8000000.00', $line->base_salary);
        $this->assertContains('contract_changed_mid_month', $line->warnings);
    }

    public function test_employee_without_contract_gets_blocking_warning(): void
    {
        $e = $this->emp();

        $line = $this->line($this->makeSheet(), $e);

        $this->assertNull($line->contract_id);
        $this->assertContains('missing_contract', $line->warnings);
        $this->assertContains('base_salary_zero', $line->warnings);
    }

    public function test_dependents_come_from_profile(): void
    {
        $e = $this->goodEmployee();
        EmployeeProfile::create(['employee_id' => $e->id, 'dependents_count' => 2]);

        $this->assertSame(2, $this->line($this->makeSheet(), $e)->dependents_count);
    }

    public function test_insured_salary_below_region_minimum_warns_but_is_not_raised(): void
    {
        $this->params();
        $this->setting($this->branchA);
        $e = $this->goodEmployee([], ['base_salary' => 3000000]);

        $line = $this->line($this->makeSheet(), $e);

        $this->assertContains('insured_below_minimum', $line->warnings);
        $this->assertSame('3000000.00', $line->insured_salary);
    }

    public function test_previous_month_copy_keeps_edits_adds_new_hires_and_drops_resignees(): void
    {
        $this->params();
        $this->setting($this->branchA);
        $stays = $this->goodEmployee();
        $leaves = $this->goodEmployee();
        $octSheet = $this->makeSheet(null, '2026-10');
        $this->service()->updateLine($this->line($octSheet, $stays), ['base_salary' => 7777000, 'insured_salary' => 7777000], $this->admin);
        $this->assertTrue($this->service()->approve($octSheet, $this->admin));
        $leaves->update(['is_active' => false, 'resigned_on' => '2026-10-25']);
        $newHire = $this->goodEmployee(['joined_at' => '2026-11-02']);

        $nov = $this->makeSheet(null, '2026-11', 'previous');

        $ids = $nov->lines()->pluck('employee_id')->all();
        $this->assertContains($stays->id, $ids);
        $this->assertNotContains($leaves->id, $ids);
        $this->assertContains($newHire->id, $ids);
        $this->assertSame('7777000.00', $this->line($nov, $stays)->base_salary);
        $this->assertSame('9000000.00', $this->line($nov, $newHire)->base_salary);
        $this->assertSame('previous', $nov->source);
    }

    public function test_previous_source_requires_an_approved_previous_sheet(): void
    {
        $this->goodEmployee();

        $this->actingAs($this->hr)->post(route('payroll-staffing.store'), ['branch_id' => $this->branchA->id, 'period_month' => '2026-11', 'source' => 'previous', '_modal' => 'create-staffing-sheet'])
            ->assertSessionHasErrors('source');
        $this->assertSame(0, PayrollStaffingSheet::count());
    }

    public function test_manual_source_creates_empty_sheet_and_unique_branch_month_is_enforced(): void
    {
        $this->goodEmployee();
        $form = ['branch_id' => $this->branchA->id, 'period_month' => '2026-11', 'source' => 'manual', '_modal' => 'create-staffing-sheet'];

        $this->actingAs($this->hr)->post(route('payroll-staffing.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(0, PayrollStaffingLine::count());
        $this->actingAs($this->hr)->post(route('payroll-staffing.store'), $form)->assertSessionHasErrors('period_start');
        $this->assertSame(1, PayrollStaffingSheet::count());
    }

    public function test_period_must_start_on_first_day(): void
    {
        $this->actingAs($this->hr)->post(route('payroll-staffing.store'), ['branch_id' => $this->branchA->id, 'period_start' => '2026-11-15', 'source' => 'contracts'])
            ->assertSessionHasErrors('period_start');
        $this->assertSame(0, PayrollStaffingSheet::count());
    }

    public function test_due_date_defaults_from_branch_setting(): void
    {
        $this->setting($this->branchA, ['staffing_due_day' => 5]);

        $this->assertSame('2026-11-05', $this->makeSheet()->due_on->toDateString());
    }

    // ------------------------------------------------------------------ duyệt, mở lại, chỉ đọc

    public function test_approve_happy_path_and_second_approve_is_idempotent(): void
    {
        $this->goodEmployee();
        $sheet = $this->makeSheet();

        $this->actingAs($this->director)->post(route('payroll-staffing.approve', $sheet))->assertRedirect(route('payroll-staffing.show', $sheet))->assertSessionHas('success');
        $sheet->refresh();
        $this->assertSame('approved', $sheet->status);
        $this->assertSame($this->director->id, $sheet->approved_by);
        $firstAt = $sheet->approved_at->toDateTimeString();

        Carbon::setTestNow('2026-11-18 15:00:00');
        $this->actingAs($this->director)->post(route('payroll-staffing.approve', $sheet))->assertRedirect()->assertSessionHas('warning');
        $this->assertSame($firstAt, $sheet->fresh()->approved_at->toDateTimeString());
        $this->assertSame(1, $this->logCount('approved_payroll_staffing_sheet'));
    }

    public function test_approve_is_blocked_while_lines_have_blocking_warnings(): void
    {
        $this->goodEmployee();
        $noContract = $this->emp();
        $sheet = $this->makeSheet();

        $this->actingAs($this->admin)->post(route('payroll-staffing.approve', $sheet))->assertSessionHasErrors('sheet');
        $this->assertSame('draft', $sheet->fresh()->status);
        $this->assertContains('missing_contract', $this->line($sheet, $noContract)->warnings);

        $this->actingAs($this->admin)->delete(route('payroll-staffing-lines.destroy', $this->line($sheet, $noContract)))->assertRedirect();
        $this->actingAs($this->admin)->post(route('payroll-staffing.approve', $sheet))->assertSessionHasNoErrors();
        $this->assertSame('approved', $sheet->fresh()->status);
    }

    public function test_cannot_approve_an_empty_sheet(): void
    {
        $sheet = $this->makeSheet(null, '2026-11', 'manual');

        $this->actingAs($this->admin)->post(route('payroll-staffing.approve', $sheet))->assertSessionHasErrors('sheet');
        $this->assertSame('draft', $sheet->fresh()->status);
    }

    public function test_approved_sheet_is_read_only_for_every_mutation(): void
    {
        $e = $this->goodEmployee();
        $other = $this->goodEmployee(['branch_id' => $this->branchA->id, 'joined_at' => '2026-11-03']);
        $sheet = $this->makeSheet();
        $line = $this->line($sheet, $e);
        $this->service()->approve($sheet, $this->admin);
        $addable = $this->emp();

        $this->actingAs($this->admin)->put(route('payroll-staffing-lines.update', $line), $this->lineForm(['base_salary' => '1']))->assertStatus(422);
        $this->actingAs($this->admin)->delete(route('payroll-staffing-lines.destroy', $line))->assertStatus(422);
        $this->actingAs($this->admin)->post(route('payroll-staffing-lines.store', $sheet), ['employee_id' => $addable->id])->assertStatus(422);
        $this->actingAs($this->admin)->post(route('payroll-staffing.sync', $sheet))->assertStatus(422);
        $this->actingAs($this->admin)->delete(route('payroll-staffing.destroy', $sheet))->assertStatus(422);

        $this->assertSame('9000000.00', $line->fresh()->base_salary);
        $this->assertSame(2, $sheet->lines()->count());
        $this->assertNotNull(PayrollStaffingSheet::find($sheet->id));
        $this->assertNotNull($other);
    }

    public function test_reopen_requires_a_reason_and_records_it(): void
    {
        $this->goodEmployee();
        $sheet = $this->makeSheet();
        $this->service()->approve($sheet, $this->admin);

        $this->actingAs($this->admin)->post(route('payroll-staffing.reopen', $sheet), ['_modal' => 'reopen-staffing-sheet'])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post(route('payroll-staffing.reopen', $sheet), ['reason' => str_repeat('x', 501)])->assertSessionHasErrors('reason');
        $this->assertSame('approved', $sheet->fresh()->status);

        $this->actingAs($this->admin)->post(route('payroll-staffing.reopen', $sheet), ['reason' => 'Bổ sung nhân viên mới'])->assertSessionHasNoErrors()->assertRedirect();
        $sheet->refresh();
        $this->assertSame('draft', $sheet->status);
        $this->assertSame(1, $sheet->reopened_count);
        $this->assertSame('Bổ sung nhân viên mới', $sheet->last_reopen_reason);
        $this->assertNull($sheet->approved_at);
        $this->assertSame(1, $this->logCount('reopened_payroll_staffing_sheet'));
    }

    public function test_reopen_of_a_draft_is_rejected(): void
    {
        $sheet = $this->makeSheet();

        $this->actingAs($this->admin)->post(route('payroll-staffing.reopen', $sheet), ['reason' => 'Thử'])->assertSessionHasErrors('reason');
        $this->assertSame(0, $sheet->fresh()->reopened_count);
    }

    public function test_reopen_is_blocked_when_the_payroll_period_is_locked(): void
    {
        $this->goodEmployee();
        $sheet = $this->makeSheet();
        $this->service()->approve($sheet, $this->admin);

        // Bảng payroll_periods thuộc 6c: dùng bảng thật nếu đã có, nếu chưa thì giả lập tối thiểu các cột service kiểm tra.
        $stub = ! Schema::hasTable('payroll_periods');
        if ($stub) {
            Schema::create('payroll_periods', function ($table) {
                $table->id();
                $table->unsignedBigInteger('branch_id');
                $table->date('period_start');
                $table->string('status', 20);
            });
        }
        try {
            DB::table('payroll_periods')->insert(['branch_id' => $this->branchA->id, 'period_start' => '2026-11-01', 'status' => 'draft']
                + ($stub ? [] : ['period_end' => '2026-11-30', 'staffing_sheet_id' => $sheet->id, 'created_at' => now(), 'updated_at' => now()]));
            $this->actingAs($this->admin)->post(route('payroll-staffing.reopen', $sheet), ['reason' => 'Thử mở'])->assertSessionHasNoErrors();
            $this->assertSame('draft', $sheet->fresh()->status, 'Kỳ lương chưa chốt thì được mở lại');

            $this->service()->approve($sheet->fresh(), $this->admin);
            DB::table('payroll_periods')->update(['status' => 'locked']);
            $this->actingAs($this->admin)->post(route('payroll-staffing.reopen', $sheet), ['reason' => 'Thử mở lại'])->assertSessionHasErrors('reason');
            $this->assertSame('approved', $sheet->fresh()->status);
        } finally {
            if ($stub) {
                Schema::dropIfExists('payroll_periods');
            }
        }
    }

    public function test_destroy_draft_sheet_removes_its_lines(): void
    {
        $this->goodEmployee();
        $sheet = $this->makeSheet();

        $this->actingAs($this->hr)->delete(route('payroll-staffing.destroy', $sheet))->assertRedirect(route('payroll-staffing.index'));

        $this->assertNull(PayrollStaffingSheet::find($sheet->id));
        $this->assertSame(0, PayrollStaffingLine::count());
        $this->assertSame(1, $this->logCount('deleted_payroll_staffing_sheet'));
    }

    // ------------------------------------------------------------------ sửa dòng, đồng bộ

    public function test_update_line_recomputes_estimates_marks_manual_and_logs(): void
    {
        $this->params();
        $this->setting($this->branchA);
        $e = $this->goodEmployee([], ['performance_salary' => 0]);
        $sheet = $this->makeSheet();
        $line = $this->line($sheet, $e);

        $this->actingAs($this->hr)->put(route('payroll-staffing-lines.update', $line), $this->lineForm([
            'base_salary' => '10.000.000', 'insured_salary' => '10000000', 'dependents_count' => '2', 'allowances' => ['phone' => '400000', 'meal' => '30000'],
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $line->refresh();
        $this->assertSame('10000000.00', $line->base_salary);
        $this->assertTrue($line->is_manual_edited);
        $this->assertSame(2, $line->dependents_count);
        // 10.000.000 + 400.000 + 30.000 x 26
        $this->assertSame('11180000.00', $line->estimated_gross);
        $this->assertEqualsCanonicalizing(['phone', 'meal'], collect($line->allowances)->pluck('code')->all());
        $log = Activity::where('description', 'updated_payroll_staffing_line')->firstOrFail();
        $this->assertSame('payroll', $log->log_name);
        $this->assertSame($line->id, $log->properties['line_id']);
        $this->assertSame('updated_payroll_staffing_line', $log->description);
    }

    public function test_update_line_validation_rules(): void
    {
        $e = $this->goodEmployee();
        $line = $this->line($this->makeSheet(), $e);
        $put = fn (array $o) => $this->actingAs($this->hr)->put(route('payroll-staffing-lines.update', $line), $this->lineForm($o));

        $put(['base_salary' => '-5'])->assertSessionHasErrors('base_salary');
        $put(['base_salary' => '1e5'])->assertSessionHasErrors('base_salary');
        $put(['insured_salary' => 'abc'])->assertSessionHasErrors('insured_salary');
        $put(['pit_method' => 'weird'])->assertSessionHasErrors('pit_method');
        $put(['pay_basis' => 'daily'])->assertSessionHasErrors('pay_basis');
        $put(['pay_basis' => 'hourly'])->assertSessionHasErrors('hourly_rate');
        $put(['allowances' => ['not_a_component' => '1000']])->assertSessionHasErrors('allowances.not_a_component');
        $put(['allowances' => ['meal' => '-1']])->assertSessionHasErrors('allowances.meal');
        $this->assertFalse($line->fresh()->is_manual_edited);
    }

    public function test_hourly_pay_basis_estimates_from_rate_hours_and_days(): void
    {
        $this->params();
        $this->setting($this->branchA);
        $e = $this->goodEmployee([], ['performance_salary' => 0]);
        $line = $this->line($this->makeSheet(), $e);

        $this->actingAs($this->hr)->put(route('payroll-staffing-lines.update', $line), $this->lineForm([
            'pay_basis' => 'hourly', 'hourly_rate' => '30000', 'base_salary' => '0', 'insured_salary' => '0', 'is_insured' => '0',
        ]))->assertSessionHasNoErrors();

        $line->refresh();
        $this->assertSame('hourly', $line->pay_basis);
        $this->assertSame('6240000.00', $line->estimated_gross); // 30.000 x 8 giờ x 26 ngày
        $this->assertSame('6240000.00', $line->estimated_employer_cost);
        $this->assertFalse($line->hasWarning('base_salary_zero'));
        $this->assertSame([], $line->blockingWarnings());
    }

    public function test_hourly_without_rate_is_blocking_at_service_level(): void
    {
        $e = $this->goodEmployee();
        $sheet = $this->makeSheet();
        $line = $this->line($sheet, $e);

        $this->service()->updateLine($line, ['pay_basis' => 'hourly', 'hourly_rate' => null, 'is_insured' => false], $this->admin);

        $this->assertContains('hourly_rate_missing', $line->fresh()->warnings);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->service()->approve($sheet, $this->admin);
    }

    public function test_sync_keeps_manual_lines_refreshes_others_and_adds_new_hires(): void
    {
        $manual = $this->goodEmployee();
        $auto = $this->goodEmployee();
        $sheet = $this->makeSheet();
        $this->service()->updateLine($this->line($sheet, $manual), ['base_salary' => 5555000], $this->admin);
        $manualContract = $manual->contracts()->first();
        $manualContract->update(['base_salary' => 12000000]);
        $auto->contracts()->first()->update(['base_salary' => 11000000]);
        $newHire = $this->goodEmployee();

        $this->actingAs($this->hr)->post(route('payroll-staffing.sync', $sheet))->assertSessionHasNoErrors();

        $this->assertSame('5555000.00', $this->line($sheet, $manual)->base_salary);
        $this->assertSame('11000000.00', $this->line($sheet, $auto)->base_salary);
        $this->assertTrue($sheet->lines()->where('employee_id', $newHire->id)->exists());

        $this->actingAs($this->hr)->post(route('payroll-staffing.sync', $sheet), ['reset_manual' => 1]);
        $this->assertSame('12000000.00', $this->line($sheet, $manual)->base_salary);
        $this->assertFalse($this->line($sheet, $manual)->is_manual_edited);
    }

    public function test_add_employee_validates_branch_and_duplicates(): void
    {
        $inSheet = $this->goodEmployee();
        $sheet = $this->makeSheet();
        $new = $this->goodEmployee(['joined_at' => '2026-11-03'], ['base_salary' => 8000000]);
        $foreign = $this->goodEmployee(['branch_id' => $this->branchB->id]);

        $this->actingAs($this->hr)->post(route('payroll-staffing-lines.store', $sheet), ['employee_id' => $inSheet->id])->assertSessionHasErrors('employee_id');
        $this->actingAs($this->hr)->post(route('payroll-staffing-lines.store', $sheet), ['employee_id' => $foreign->id])->assertSessionHasErrors('employee_id');
        $this->actingAs($this->hr)->post(route('payroll-staffing-lines.store', $sheet), ['employee_id' => $new->id])->assertSessionHasNoErrors();

        $line = $this->line($sheet, $new);
        $this->assertSame('8000000.00', $line->base_salary);
        $this->assertTrue($line->is_manual_edited);
        $this->assertSame(1, $this->logCount('added_payroll_staffing_line'));
    }

    public function test_remove_line_logs_and_deletes(): void
    {
        $e = $this->goodEmployee();
        $sheet = $this->makeSheet();

        $this->actingAs($this->hr)->delete(route('payroll-staffing-lines.destroy', $this->line($sheet, $e)))->assertRedirect(route('payroll-staffing.show', $sheet));

        $this->assertSame(0, $sheet->lines()->count());
        $this->assertSame(1, $this->logCount('removed_payroll_staffing_line'));
    }

    // ------------------------------------------------------------------ quyền, phạm vi

    public function test_guest_is_redirected_to_login_on_every_route(): void
    {
        $e = $this->goodEmployee();
        $sheet = $this->makeSheet();

        foreach ($this->routes($sheet, $this->line($sheet, $e)) as [$method, $url]) {
            $this->{$method}($url)->assertRedirect(route('login'));
        }
    }

    public function test_users_without_permission_get_403_on_every_route(): void
    {
        $e = $this->goodEmployee();
        $sheet = $this->makeSheet();
        $routes = $this->routes($sheet, $this->line($sheet, $e));

        foreach ([$this->staff, $this->manager, $this->teamLeader] as $user) {
            foreach ($routes as [$method, $url]) {
                $this->actingAs($user)->{$method}($url)->assertForbidden();
            }
        }
        $this->assertSame('draft', $sheet->fresh()->status);
    }

    public function test_director_can_view_and_approve_in_own_branch_but_not_edit_or_export(): void
    {
        $e = $this->goodEmployee();
        $sheet = $this->makeSheet();
        $line = $this->line($sheet, $e);

        $this->actingAs($this->director)->get(route('payroll-staffing.index'))->assertOk();
        $this->actingAs($this->director)->get(route('payroll-staffing.show', $sheet))->assertOk()->assertDontSee('Đồng bộ từ hợp đồng');
        $this->actingAs($this->director)->get(route('payroll-staffing.export', $sheet))->assertForbidden();
        $this->actingAs($this->director)->post(route('payroll-staffing.store'), ['branch_id' => $this->branchA->id, 'period_month' => '2026-12', 'source' => 'manual'])->assertForbidden();
        $this->actingAs($this->director)->post(route('payroll-staffing.sync', $sheet))->assertForbidden();
        $this->actingAs($this->director)->put(route('payroll-staffing-lines.update', $line), $this->lineForm())->assertForbidden();
        $this->actingAs($this->director)->delete(route('payroll-staffing.destroy', $sheet))->assertForbidden();
        $this->actingAs($this->director)->post(route('payroll-staffing.approve', $sheet))->assertRedirect();
        $this->assertSame('approved', $sheet->fresh()->status);
    }

    public function test_hr_cannot_approve_and_admin_can_do_everything(): void
    {
        $this->goodEmployee();
        $sheet = $this->makeSheet();

        $this->actingAs($this->hr)->post(route('payroll-staffing.approve', $sheet))->assertForbidden();
        $this->actingAs($this->hr)->post(route('payroll-staffing.reopen', $sheet), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->admin)->post(route('payroll-staffing.approve', $sheet))->assertRedirect()->assertSessionHas('success');
    }

    public function test_director_of_branch_a_cannot_touch_branch_b_sheet(): void
    {
        $eB = $this->goodEmployee(['branch_id' => $this->branchB->id]);
        $sheetB = $this->makeSheet($this->branchB);
        $lineB = $this->line($sheetB, $eB);
        $sheetA = $this->makeSheet($this->branchA);

        $this->actingAs($this->director)->get(route('payroll-staffing.show', $sheetB))->assertForbidden();
        $this->actingAs($this->director)->post(route('payroll-staffing.approve', $sheetB))->assertForbidden();
        $this->actingAs($this->director)->post(route('payroll-staffing.reopen', $sheetB), ['reason' => 'x'])->assertForbidden();
        $this->assertSame('draft', $sheetB->fresh()->status);

        $list = $this->actingAs($this->director)->get(route('payroll-staffing.index'))->assertOk();
        $list->assertSee(route('payroll-staffing.show', $sheetA));
        $list->assertDontSee(route('payroll-staffing.show', $sheetB));
    }

    public function test_branch_scope_applies_to_create_and_line_changes_for_scoped_editor(): void
    {
        // Gán thêm quyền sửa cho director để kiểm tra phạm vi chi nhánh của thao tác ghi.
        $this->directorB->givePermissionTo('edit-payroll-staffing');
        $this->director->givePermissionTo('edit-payroll-staffing');
        $e = $this->goodEmployee();
        $sheetA = $this->makeSheet();
        $lineA = $this->line($sheetA, $e);

        $this->actingAs($this->directorB)->post(route('payroll-staffing.store'), ['branch_id' => $this->branchA->id, 'period_month' => '2026-12', 'source' => 'manual'])->assertForbidden();
        $this->actingAs($this->directorB)->put(route('payroll-staffing-lines.update', $lineA), $this->lineForm())->assertForbidden();
        $this->actingAs($this->directorB)->delete(route('payroll-staffing-lines.destroy', $lineA))->assertForbidden();
        $this->actingAs($this->directorB)->post(route('payroll-staffing.sync', $sheetA))->assertForbidden();
        $this->actingAs($this->directorB)->post(route('payroll-staffing-lines.store', $sheetA), ['employee_id' => $e->id])->assertForbidden();
        $this->actingAs($this->director)->put(route('payroll-staffing-lines.update', $lineA), $this->lineForm(['base_salary' => '9100000']))->assertSessionHasNoErrors();
        $this->assertSame('9100000.00', $lineA->fresh()->base_salary);
    }

    // ------------------------------------------------------------------ xuất Excel

    public function test_export_is_limited_to_users_with_export_payroll_and_downloads_xlsx(): void
    {
        $this->goodEmployee();
        $sheet = $this->makeSheet();

        $this->actingAs($this->hr)->get(route('payroll-staffing.export', $sheet))->assertOk()
            ->assertHeader('content-disposition');
        $this->assertStringContainsString('.xlsx', (string) $this->actingAs($this->admin)->get(route('payroll-staffing.export', $sheet))->headers->get('content-disposition'));
        $this->actingAs($this->director)->get(route('payroll-staffing.export', $sheet))->assertForbidden();
        $this->assertSame(2, $this->logCount('exported_payroll_staffing_sheet'));
    }

    public function test_export_neutralises_formula_injection(): void
    {
        foreach (['=1+1', '+cmd', '-2', '@SUM(A1)'] as $text) {
            $this->assertSame("'".$text, PayrollStaffingExport::safe($text));
        }
        $this->assertSame('Bình thường', PayrollStaffingExport::safe('Bình thường'));
        $this->assertSame('', PayrollStaffingExport::safe(null));

        $e = $this->goodEmployee(['name' => '=HYPERLINK("http://x")']);
        $sheet = $this->makeSheet();
        $this->service()->updateLine($this->line($sheet, $e), ['note' => '@evil'], $this->admin);
        $lines = $sheet->lines()->with('employee')->get();
        $row = PayrollStaffingExport::rows($sheet, $lines, [])->first();

        $this->assertSame("'=HYPERLINK(\"http://x\")", $row[2]);
        $this->assertSame("'@evil", end($row));
    }

    // ------------------------------------------------------------------ hiển thị

    public function test_show_page_renders_with_missing_parameters_and_warns(): void
    {
        $e = $this->goodEmployee();
        $sheet = $this->makeSheet(); // không có tham số nào

        $line = $this->line($sheet, $e);
        $this->assertNull($line->estimated_employer_cost);
        $this->assertNotSame('0.00', $line->estimated_gross);
        $this->assertContains('missing_parameter:insurance.employer_rates', $line->warnings);

        $this->actingAs($this->admin)->get(route('payroll-staffing.show', $sheet))->assertOk()
            ->assertSee('Chưa có tham số', false)->assertSee('Cơ cấu nhân sự 11/2026');
    }

    public function test_show_page_shows_unverified_banner_and_is_not_cacheable(): void
    {
        $this->params();
        $this->goodEmployee();
        $sheet = $this->makeSheet();

        $response = $this->actingAs($this->admin)->get(route('payroll-staffing.show', $sheet));

        $response->assertOk()->assertSee('data-payroll-unverified-banner', false);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_show_page_lists_dynamic_allowance_columns_and_hides_edit_controls_when_approved(): void
    {
        $this->goodEmployee([], ['allowances' => [['name' => 'Ăn ca', 'amount' => 30000, 'unit' => 'workday', 'insured' => false, 'prorated' => true]]]);
        $sheet = $this->makeSheet();

        $this->actingAs($this->admin)->get(route('payroll-staffing.show', $sheet))->assertOk()->assertSee('data-col="a_meal"', false)->assertSee('Đồng bộ từ hợp đồng');

        $this->service()->approve($sheet, $this->admin);
        $this->actingAs($this->admin)->get(route('payroll-staffing.show', $sheet))->assertOk()->assertDontSee('Đồng bộ từ hợp đồng')
            ->assertDontSee('openEditStaffingLine(this)', false)->assertSee('Mở lại');
    }

    public function test_show_query_count_does_not_grow_with_employee_count(): void
    {
        $this->params();
        $this->setting($this->branchA);
        for ($i = 0; $i < 5; $i++) {
            $this->goodEmployee([], ['allowances' => [['name' => 'Ăn ca', 'amount' => 30000, 'unit' => 'workday', 'insured' => false, 'prorated' => true]]]);
        }
        $small = $this->makeSheet(null, '2026-10');
        for ($i = 0; $i < 15; $i++) {
            $this->goodEmployee([], ['allowances' => [['name' => 'Điện thoại', 'amount' => 100000, 'unit' => 'monthly', 'insured' => false, 'prorated' => true]]]);
        }
        $large = $this->makeSheet(null, '2026-11');
        $this->assertSame(5, $small->lines()->count());
        $this->assertSame(20, $large->lines()->count());

        $count = function (PayrollStaffingSheet $sheet): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->admin)->get(route('payroll-staffing.show', $sheet))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $count($small); // làm nóng cache quyền
        $a = $count($small);
        $b = $count($large);

        $this->assertLessThanOrEqual(2, $b - $a, "5 NV: {$a} query, 20 NV: {$b} query");
    }

    public function test_index_lists_sheets_with_overdue_counter(): void
    {
        $this->goodEmployee();
        $sheet = $this->makeSheet();
        $sheet->update(['due_on' => '2026-11-10']);

        $this->actingAs($this->hr)->get(route('payroll-staffing.index'))->assertOk()->assertSee('quá hạn')->assertSee('Chi nhánh A');
        $this->actingAs($this->hr)->get(route('payroll-staffing.index', ['status' => 'approved']))->assertOk()->assertSee('Chưa có cơ cấu nhân sự nào');
    }

    public function test_sample_seeder_builds_previous_approved_and_current_draft_sheets_idempotently(): void
    {
        $this->seed(\Database\Seeders\HrDotASampleSeeder::class);
        $this->seed(\Database\Seeders\HrDotCSampleSeeder::class);

        $branch = Branch::where('code', 'DSE')->firstOrFail();
        $sheets = PayrollStaffingSheet::where('branch_id', $branch->id)->orderBy('period_start')->get();
        $this->assertCount(2, $sheets);
        $this->assertSame('approved', $sheets[0]->status);
        $this->assertSame('draft', $sheets[1]->status);
        $this->assertSame('previous', $sheets[1]->source);
        $this->assertGreaterThan(0, $sheets[1]->lines()->count());
        $this->assertSame(0, EmployeeContract::where('number', 'like', 'DA-HD-%')->where('base_salary', 0)->count());

        $lines = PayrollStaffingLine::count();
        $this->seed(\Database\Seeders\HrDotCSampleSeeder::class);
        $this->assertSame(2, PayrollStaffingSheet::where('branch_id', $branch->id)->count());
        $this->assertSame($lines, PayrollStaffingLine::count());
    }

    public function test_application_code_still_contains_no_hardcoded_legal_numbers_in_staffing_code(): void
    {
        $pattern = '/(?<![\d.])(0\.08|0\.105|0\.015|0\.175|0\.215|11[.,_]?000[.,_]?000|4[.,_]?400[.,_]?000|2[.,_]?340[.,_]?000|4[.,_]?960[.,_]?000|1[.,_]?800[.,_]?000)(?![\d])/';
        foreach (['app/Services/Hr/Payroll/StaffingSheetService.php', 'app/Http/Controllers/PayrollStaffingController.php', 'app/Exports/PayrollStaffingExport.php'] as $file) {
            $this->assertSame(0, preg_match($pattern, (string) file_get_contents(base_path($file))), $file);
        }
    }
}
