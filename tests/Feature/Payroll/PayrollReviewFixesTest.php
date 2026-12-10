<?php

namespace Tests\Feature\Payroll;

use App\Exports\PayrollStaffingExport;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\PayrollBranchSetting;
use App\Models\PayrollComponent;
use App\Models\PayrollParameter;
use App\Models\PayrollStaffingLine;
use App\Models\PayrollStaffingSheet;
use App\Models\Team;
use App\Models\User;
use App\Services\Hr\Inbox\HrInboxContext;
use App\Services\Hr\Inbox\Providers\InsuredBelowMinimumProvider;
use App\Services\Hr\Payroll\PayrollComponentCatalog;
use App\Services\Hr\Payroll\PayrollParameterService;
use App\Services\Hr\Payroll\StaffingSheetService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Database\Seeders\PayrollParameterDefaultsSeeder;
use Database\Seeders\PayrollSettingsPermissionsSeeder;
use Database\Seeders\PayrollStaffingPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Hồi quy cho các lỗi Reviewer báo ở M6a (thiết lập tính lương) và M6b (cơ cấu nhân sự tháng). */
class PayrollReviewFixesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;

    private User $admin;

    private User $admin2;

    private User $admin3;

    private User $hr;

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
        $this->admin = $this->userWithRole('admin');
        $this->admin2 = $this->userWithRole('admin');
        $this->admin3 = $this->userWithRole('admin');
        $this->hr = $this->userWithRole('hr');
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

    private function emp(Branch $branch, array $o = []): Employee
    {
        $n = ++$this->seq;
        $team = Team::firstOrCreate(['branch_id' => $branch->id, 'code' => 'T'.$branch->id], ['name' => 'Bộ phận '.$branch->id, 'is_active' => true, 'is_office' => true]);

        return Employee::create($o + ['code' => 'NV'.str_pad((string) $n, 3, '0', STR_PAD_LEFT), 'name' => 'Nhân viên '.$n, 'branch_id' => $branch->id, 'team_id' => $team->id,
            'is_active' => true, 'employment_type' => 'full_time', 'is_office' => true, 'joined_at' => '2025-01-01']);
    }

    private function contract(Employee $e, array $o = []): EmployeeContract
    {
        return EmployeeContract::create($o + ['employee_id' => $e->id, 'number' => 'HD-'.(++$this->seq), 'type' => 'fixed_12', 'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31', 'base_salary' => 9000000, 'performance_salary' => 1000000, 'position_title' => 'Nhân viên', 'allowances' => []]);
    }

    private function setting(Branch $branch): PayrollBranchSetting
    {
        return PayrollBranchSetting::create(['branch_id' => $branch->id, 'wage_region' => 'I', 'standard_days_mode' => 'fixed', 'standard_days_fixed' => 26,
            'standard_hours_per_day' => 8, 'staffing_due_day' => null]);
    }

    private function service(): StaffingSheetService
    {
        return app(StaffingSheetService::class);
    }

    private function makeSheet(?Branch $branch = null): PayrollStaffingSheet
    {
        return $this->service()->create($branch ?? $this->branchA, Carbon::parse('2026-11-01'), 'contracts', $this->admin);
    }

    private function param(array $o = []): PayrollParameter
    {
        return PayrollParameter::create($o + ['key' => 'payroll.rounding_unit', 'branch_id' => null, 'value' => 10, 'effective_from' => '2026-01-01',
            'legal_basis' => 'Căn cứ thử nghiệm', 'created_by' => $this->admin->id]);
    }

    private function paramData(array $o = []): array
    {
        return $o + ['value' => 10, 'effective_from' => '2026-01-01', 'legal_basis' => 'Căn cứ thử nghiệm', 'note' => null];
    }

    private function otherTotal(PayrollStaffingLine $line): int
    {
        return (int) collect($line->refresh()->allowances)->where('code', 'other_taxable')->sum('amount');
    }

    private function otherEntries(PayrollStaffingLine $line): int
    {
        return collect($line->refresh()->allowances)->where('code', 'other_taxable')->count();
    }

    // ------------------------------------------------------------------ LỚN 1: phụ cấp không cộng dồn

    public function test_saving_a_line_with_two_other_taxable_entries_never_accumulates(): void
    {
        $this->seed(PayrollParameterDefaultsSeeder::class);
        $this->setting($this->branchA);
        $e = $this->emp($this->branchA);
        // Hai khoản lạ khác calc_type cùng rơi vào mã other_taxable: một theo ngày công, một cố định theo tháng.
        $this->contract($e, ['allowances' => [
            ['name' => 'Trợ cấp lạ', 'amount' => 300000, 'unit' => 'monthly', 'insured' => false, 'prorated' => false],
            ['name' => 'Khoản kỳ lạ', 'amount' => 200000, 'unit' => 'workday', 'insured' => false, 'prorated' => true],
        ]]);
        $sheet = $this->makeSheet();
        $line = PayrollStaffingLine::where('sheet_id', $sheet->id)->firstOrFail();
        $this->assertSame(2, $this->otherEntries($line));
        $this->assertSame(500000, $this->otherTotal($line));

        // Form gửi TỔNG theo mã; lưu hai lần chỉ đổi ghi chú => tổng không đổi.
        foreach (['ghi chú 1', 'ghi chú 2'] as $note) {
            $this->service()->updateLine($line, ['note' => $note, 'allowances' => ['other_taxable' => 500000]], $this->admin);
            $this->assertSame(500000, $this->otherTotal($line));
        }

        // Đổi tổng thành 700.000 rồi lưu lặp: gộp thành đúng một mục 700.000, không thành 900.000.
        foreach ([1, 2] as $_) {
            $this->service()->updateLine($line, ['allowances' => ['other_taxable' => 700000]], $this->admin);
            $this->assertSame(700000, $this->otherTotal($line));
            $this->assertSame(1, $this->otherEntries($line));
        }

        // Về 0 thì xoá mọi mục cùng mã.
        $this->service()->updateLine($line, ['allowances' => ['other_taxable' => 0]], $this->admin);
        $this->assertSame(0, $this->otherEntries($line));
    }

    public function test_saving_through_the_form_twice_keeps_the_total_stable(): void
    {
        $this->seed(PayrollParameterDefaultsSeeder::class);
        $this->setting($this->branchA);
        $e = $this->emp($this->branchA);
        $this->contract($e, ['allowances' => [
            ['name' => 'Trợ cấp lạ', 'amount' => 300000, 'unit' => 'monthly', 'insured' => false, 'prorated' => false],
            ['name' => 'Khoản kỳ lạ', 'amount' => 200000, 'unit' => 'workday', 'insured' => false, 'prorated' => true],
        ]]);
        $line = PayrollStaffingLine::where('sheet_id', $this->makeSheet()->id)->firstOrFail();
        $form = ['pay_basis' => 'monthly', 'base_salary' => '9000000', 'performance_salary' => '1000000', 'insured_salary' => '9000000', 'is_insured' => '1',
            'pit_method' => 'progressive', 'dependents_count' => '0', '_modal' => 'edit-staffing-line', 'allowances' => ['other_taxable' => '500000']];

        $this->actingAs($this->hr)->put(route('payroll-staffing-lines.update', $line), $form + ['note' => 'a'])->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->put(route('payroll-staffing-lines.update', $line), $form + ['note' => 'b'])->assertSessionHasNoErrors();

        $this->assertSame(500000, $this->otherTotal($line));
    }

    // ------------------------------------------------------------------ LỚN 2: người xác nhận khác người tạo và người sửa cuối

    public function test_last_editor_cannot_verify_a_value_they_changed_and_creator_cannot_either(): void
    {
        $svc = app(PayrollParameterService::class);
        $parameter = $this->param(['created_by' => $this->admin->id]);

        $svc->update($parameter, $this->paramData(['value' => 25]), $this->admin2);
        $parameter->refresh();
        $this->assertSame($this->admin2->id, $parameter->updated_by);
        $this->assertSame($this->admin->id, $parameter->created_by);

        foreach ([$this->admin2, $this->admin] as $blocked) { // người sửa cuối và người tạo đều bị chặn
            try {
                $svc->verify($parameter, $blocked);
                $this->fail('Người tạo/người sửa cuối không được tự xác nhận.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('verify', $e->errors());
            }
            $this->assertFalse($parameter->refresh()->isVerified());
        }

        // Chỉ người khác cả hai mới xác nhận được.
        $this->assertTrue($svc->verify($parameter, $this->admin3));
        $this->assertSame($this->admin3->id, $parameter->refresh()->verified_by);
    }

    public function test_updated_by_is_recorded_through_the_ui_and_blocks_self_verify(): void
    {
        $parameter = $this->param(['created_by' => $this->admin->id]);

        $this->actingAs($this->admin2)->put(route('payroll-parameters.update', $parameter), ['effective_from' => '2026-01-01', 'legal_basis' => 'Căn cứ thử nghiệm', 'value' => '30'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame($this->admin2->id, $parameter->refresh()->updated_by);

        $this->actingAs($this->admin2)->post(route('payroll-parameters.verify', $parameter), ['confirm' => 1])->assertSessionHas('error');
        $this->assertFalse($parameter->refresh()->isVerified());
    }

    public function test_note_only_edit_keeps_updated_by_and_verification(): void
    {
        $svc = app(PayrollParameterService::class);
        $parameter = $this->param(['created_by' => $this->admin->id, 'verified_at' => now(), 'verified_by' => $this->admin2->id]);

        $svc->update($parameter, $this->paramData(['note' => 'Chỉ đổi ghi chú']), $this->admin3);

        $parameter->refresh();
        $this->assertNull($parameter->updated_by);
        $this->assertTrue($parameter->isVerified());
        $this->assertSame($this->admin2->id, $parameter->verified_by);
        $this->assertSame('Chỉ đổi ghi chú', $parameter->note);
    }

    public function test_separate_verifier_setting_off_allows_self_verify(): void
    {
        \App\Models\Setting::setValue('payroll.require_separate_verifier', '0');
        $svc = app(PayrollParameterService::class);
        $parameter = $this->param(['created_by' => $this->admin->id]);
        $svc->update($parameter, $this->paramData(['value' => 11]), $this->admin2);

        $this->assertTrue($svc->verify($parameter, $this->admin2));
    }

    // ------------------------------------------------------------------ NHỎ 5: không xoá phiên bản đã xác nhận

    public function test_verified_parameter_cannot_be_deleted_until_unverified(): void
    {
        $parameter = $this->param(['verified_at' => now(), 'verified_by' => $this->admin2->id]);

        $this->actingAs($this->hr)->delete(route('payroll-parameters.destroy', $parameter))->assertSessionHas('error');
        $this->assertNotNull(PayrollParameter::find($parameter->id));

        $this->actingAs($this->admin)->post(route('payroll-parameters.unverify', $parameter))->assertSessionHas('success');
        $this->actingAs($this->hr)->delete(route('payroll-parameters.destroy', $parameter))->assertSessionHas('success');
        $this->assertNull(PayrollParameter::find($parameter->id));
    }

    // ------------------------------------------------------------------ NHỎ 6: tạo đồng thời không gây 500

    public function test_concurrent_create_returns_a_validation_error_instead_of_a_500(): void
    {
        $armed = true;
        PayrollStaffingSheet::creating(function (PayrollStaffingSheet $sheet) use (&$armed) {
            if ($armed) { // mô phỏng request khác chen vào giữa bước kiểm tra và insert
                $armed = false;
                DB::table('payroll_staffing_sheets')->insert(['branch_id' => $sheet->branch_id, 'period_start' => $sheet->period_start->toDateString(),
                    'status' => 'draft', 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        $this->actingAs($this->admin)->post(route('payroll-staffing.store'), ['branch_id' => $this->branchA->id, 'period_start' => '2026-11-01', 'source' => 'manual'])
            ->assertSessionHasErrors('period_start');
    }

    public function test_service_throws_validation_exception_on_unique_collision(): void
    {
        $armed = true;
        PayrollStaffingSheet::creating(function (PayrollStaffingSheet $sheet) use (&$armed) {
            if ($armed) {
                $armed = false;
                DB::table('payroll_staffing_sheets')->insert(['branch_id' => $sheet->branch_id, 'period_start' => $sheet->period_start->toDateString(),
                    'status' => 'draft', 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        try {
            $this->makeSheet();
            $this->fail('Phải ném ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('period_start', $e->errors());
        }
    }

    // ------------------------------------------------------------------ NHỎ 7: chi phí dự kiến null khi thiếu dữ liệu

    public function test_missing_insurance_data_stores_null_cost_and_totals_skip_those_lines(): void
    {
        $e = $this->emp($this->branchA);
        $this->contract($e);
        $sheet = $this->makeSheet(); // không có tham số, không có vùng lương

        $line = PayrollStaffingLine::where('sheet_id', $sheet->id)->firstOrFail();
        $this->assertNull($line->estimated_employer_cost);
        $this->assertNotNull($line->estimated_gross);

        $this->actingAs($this->admin)->get(route('payroll-staffing.show', $sheet))->assertOk()
            ->assertSee('data-cost-missing', false)->assertSee('Chưa gồm 1 dòng thiếu dữ liệu', false);
    }

    public function test_cost_is_computed_when_data_is_complete_and_equals_gross_when_not_insured(): void
    {
        $this->seed(PayrollParameterDefaultsSeeder::class);
        $this->setting($this->branchA);
        $e = $this->emp($this->branchA);
        $this->contract($e, ['type' => 'collaborator']);
        $sheet = $this->makeSheet();

        $line = PayrollStaffingLine::where('sheet_id', $sheet->id)->firstOrFail();
        $this->assertFalse($line->is_insured);
        $this->assertNotNull($line->estimated_employer_cost);
        $this->actingAs($this->admin)->get(route('payroll-staffing.show', $sheet))->assertOk()->assertDontSee('data-cost-missing', false);
    }

    // ------------------------------------------------------------------ NHỎ 8: branch_key là số nguyên

    public function test_branch_key_is_cast_to_integer_on_components_and_parameters(): void
    {
        $component = (new PayrollComponent)->setRawAttributes(['branch_key' => '0']);
        $this->assertSame(0, $component->branch_key);
        $parameter = (new PayrollParameter)->setRawAttributes(['branch_key' => '7']);
        $this->assertSame(7, $parameter->branch_key);
    }

    public function test_branch_component_overrides_system_wide_one_with_same_code(): void
    {
        $global = PayrollComponent::where('code', 'meal')->where('branch_key', 0)->first();
        $this->assertNotNull($global);
        $branchRow = $global->replicate();
        $branchRow->branch_id = $this->branchA->id;
        $branchRow->name = 'Ăn ca chi nhánh';
        $branchRow->save();

        $this->assertSame('Ăn ca chi nhánh', app(PayrollComponentCatalog::class)->forBranch($this->branchA->id)->get('meal')->name);
        $this->assertNotSame('Ăn ca chi nhánh', app(PayrollComponentCatalog::class)->forBranch(null)->get('meal')->name);
    }

    // ------------------------------------------------------------------ NHỎ 10: so sánh ngày dùng được chỉ mục

    public function test_period_start_filters_do_not_wrap_the_column_in_a_date_function(): void
    {
        $this->setting($this->branchA);
        $this->makeSheet();
        DB::enableQueryLog();
        $this->actingAs($this->admin)->get(route('payroll-staffing.index', ['month' => '2026-11']))->assertOk();
        $this->service()->hasLockedPayrollPeriod(PayrollStaffingSheet::first());
        $sql = collect(DB::getQueryLog())->pluck('query')->implode("\n");
        DB::disableQueryLog();

        $this->assertStringNotContainsString("strftime('%Y-%m-%d', \"period_start\")", $sql);
        $this->assertDoesNotMatchRegularExpression('/date\(\s*[`"]?period_start/i', $sql);
        $this->assertStringContainsString('period_start', $sql);
    }

    // ------------------------------------------------------------------ NHỎ 11: Excel

    public function test_export_money_cells_are_numeric_and_malicious_headers_are_neutralised(): void
    {
        $this->seed(PayrollParameterDefaultsSeeder::class);
        $this->setting($this->branchA);
        $e = $this->emp($this->branchA);
        $this->contract($e);
        $sheet = $this->makeSheet();
        $lines = $sheet->lines()->with('employee')->get();
        $columns = ['phone' => '=HYPERLINK("http://x","y")', 'meal' => '@evil'];

        $rows = PayrollStaffingExport::rows($sheet, $lines, $columns);
        $raw = Excel::raw(new PayrollStaffingExport($rows, $columns), ExcelWriter::XLSX);
        $file = tempnam(sys_get_temp_dir(), 'stf').'.xlsx';
        file_put_contents($file, $raw);
        // Binder tĩnh của export còn lại sẽ làm reader ép mọi ô về chuỗi: trả về binder mặc định trước khi đọc.
        \PhpOffice\PhpSpreadsheet\Cell\Cell::setValueBinder(new \PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder);
        $ws = IOFactory::load($file)->getActiveSheet();
        @unlink($file);

        // Tiêu đề: không còn ô công thức, có dấu nháy đầu.
        foreach (['O1', 'P1'] as $cell) {
            $this->assertSame(DataType::TYPE_STRING, $ws->getCell($cell)->getDataType());
            $this->assertStringStartsWith("'", (string) $ws->getCell($cell)->getValue());
        }
        // Lương cơ bản (H2) và tổng thu nhập là ô số; tên NV vẫn là chuỗi.
        $this->assertSame(DataType::TYPE_NUMERIC, $ws->getCell('H2')->getDataType());
        $this->assertEquals(9000000, $ws->getCell('H2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $ws->getCell('C2')->getDataType());
    }

    public function test_export_shows_a_dash_for_unknown_cost(): void
    {
        $e = $this->emp($this->branchA);
        $this->contract($e);
        $sheet = $this->makeSheet(); // thiếu tham số => cost null
        $row = PayrollStaffingExport::rows($sheet, $sheet->lines()->with('employee')->get(), [])->first();

        $this->assertSame('—', $row[count($row) - 3]);
    }

    // ------------------------------------------------------------------ LỚN 4: provider không query trong vòng lặp

    private function branchWithSheet(int $i): void
    {
        $branch = Branch::create(['name' => 'CN '.$i, 'code' => 'CN'.$i, 'is_active' => true]);
        PayrollBranchSetting::create(['branch_id' => $branch->id, 'wage_region' => 'I']);
        $sheet = PayrollStaffingSheet::create(['branch_id' => $branch->id, 'period_start' => '2026-11-01', 'status' => 'draft', 'source' => 'contracts']);
        $e = $this->emp($branch);
        PayrollStaffingLine::create(['sheet_id' => $sheet->id, 'employee_id' => $e->id, 'base_salary' => 1000000, 'insured_salary' => 1000000, 'is_insured' => true]);
    }

    private function providerQueries(): array
    {
        $ctx = new HrInboxContext($this->admin, Employee::query()->select('id'), null, CarbonImmutable::parse('2026-11-18'));
        DB::flushQueryLog();
        DB::enableQueryLog();
        $tasks = iterator_to_array(app(InsuredBelowMinimumProvider::class)->collect($ctx), false);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$n, count($tasks)];
    }

    public function test_insured_below_minimum_provider_query_count_is_constant_in_branch_count(): void
    {
        PayrollParameter::create(['key' => 'region.minimum_wage', 'branch_id' => null, 'value' => ['I' => 4000000, 'II' => 4000000, 'III' => 4000000, 'IV' => 4000000],
            'effective_from' => '2025-01-01', 'legal_basis' => 'Thử nghiệm']);
        foreach ([1, 2] as $i) {
            $this->branchWithSheet($i);
        }
        $this->providerQueries(); // làm nóng cache quyền
        [$small, $smallTasks] = $this->providerQueries();
        foreach (range(3, 10) as $i) {
            $this->branchWithSheet($i);
        }
        [$large, $largeTasks] = $this->providerQueries();

        $this->assertSame(2, $smallTasks);
        $this->assertSame(10, $largeTasks);
        $this->assertLessThanOrEqual(2, $large - $small, "2 chi nhánh: {$small} query, 10 chi nhánh: {$large} query");
    }

    public function test_provider_prefers_branch_specific_minimum_wage_over_system_wide(): void
    {
        PayrollParameter::create(['key' => 'region.minimum_wage', 'branch_id' => null, 'value' => ['I' => 4000000, 'II' => 4000000, 'III' => 4000000, 'IV' => 4000000],
            'effective_from' => '2025-01-01', 'legal_basis' => 'Thử nghiệm']);
        $this->branchWithSheet(1);
        $this->branchWithSheet(2);
        $second = Branch::where('code', 'CN2')->firstOrFail();
        // Chi nhánh 2 có mức riêng thấp hơn lương đóng 1.000.000 => không còn cảnh báo.
        PayrollParameter::create(['key' => 'region.minimum_wage', 'branch_id' => $second->id, 'value' => ['I' => 500000, 'II' => 500000, 'III' => 500000, 'IV' => 500000],
            'effective_from' => '2025-06-01', 'legal_basis' => 'Thử nghiệm']);

        [, $tasks] = $this->providerQueries();
        $this->assertSame(1, $tasks);
    }

    // ------------------------------------------------------------------ LỚN 3: seeder chỉ chạy ở local/testing

    public function test_defaults_seeder_creates_nothing_in_production_and_runs_in_testing(): void
    {
        $this->assertSame(0, PayrollParameter::count());

        $this->app->detectEnvironment(fn () => 'production');
        (new PayrollParameterDefaultsSeeder)->run();
        $this->assertSame(0, PayrollParameter::count());

        $this->app->detectEnvironment(fn () => 'testing');
        (new PayrollParameterDefaultsSeeder)->run();
        $this->assertSame(count(config('payroll.parameters')), PayrollParameter::count());
    }
}
