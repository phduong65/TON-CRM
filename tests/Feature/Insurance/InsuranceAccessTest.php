<?php

namespace Tests\Feature\Insurance;

use App\Models\InsuranceC12Record;
use App\Models\InsuranceChangeReport;
use App\Models\InsuranceMonthlyLine;
use App\Models\InsuranceUnitSetting;
use App\Models\PayrollParameter;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Activitylog\Models\Activity;

/** Phân quyền hai chiều, phạm vi chi nhánh, quyền riêng của tham số bảo hiểm, giao diện và xuất file. */
class InsuranceAccessTest extends InsuranceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> tên => [method, url, quyền cần có] */
    private function routes(): array
    {
        $e = $this->employeeIn($this->branchA);
        $change = InsuranceChangeReport::create(['branch_id' => $this->branchA->id, 'employee_id' => $e->id, 'period_start' => '2026-11-01', 'change_type' => 'new']);
        $c12 = InsuranceC12Record::create(['branch_id' => $this->branchA->id, 'period_start' => '2026-10-01', 'headcount' => 1, 'file_path' => 'insurance/c12/x.pdf', 'file_name' => 'x.pdf']);
        Storage::disk('local')->put('insurance/c12/x.pdf', 'pdf');

        return [
            'index' => ['get', route('insurance.index'), 'view-insurance'],
            'export' => ['get', route('insurance.export'), 'export-insurance'],
            'report' => ['post', route('insurance.changes.report', $change), 'manage-insurance'],
            'c12.index' => ['get', route('insurance.c12.index'), 'view-insurance'],
            'c12.store' => ['post', route('insurance.c12.store'), 'upload-c12'],
            'c12.update' => ['put', route('insurance.c12.update', $c12), 'upload-c12'],
            'c12.download' => ['get', route('insurance.c12.download', $c12), 'view-insurance'],
            'settings.index' => ['get', route('insurance.settings.index'), 'view-insurance'],
            'settings.update' => ['put', route('insurance.settings.update', $this->branchA), 'edit-insurance-settings'],
        ];
    }

    private function hit(User $user, string $method, string $url)
    {
        return $this->actingAs($user)->{$method}($url);
    }

    public function test_guests_are_sent_to_login_on_every_route(): void
    {
        foreach ($this->routes() as $name => [$method, $url]) {
            $this->{$method}($url)->assertRedirect(route('login'), "guest {$name}");
        }
    }

    public function test_manager_and_staff_get_403_on_every_route(): void
    {
        foreach ($this->routes() as $name => [$method, $url]) {
            $this->hit($this->manager, $method, $url)->assertForbidden("manager {$name}");
            $this->hit($this->staff, $method, $url)->assertForbidden("staff {$name}");
        }
    }

    public function test_each_route_requires_exactly_its_permission(): void
    {
        $routes = $this->routes();
        foreach ($routes as $name => [$method, $url, $permission]) {
            $with = $this->userWith([$permission]);
            $this->assertNotSame(403, $this->hit($with, $method, $url)->getStatusCode(), "{$name} phải qua khi có {$permission}");
            $others = array_diff(['view-insurance', 'manage-insurance', 'edit-insurance-settings', 'export-insurance', 'upload-c12'], [$permission]);
            $without = $this->userWith($others);
            $this->assertSame(403, $this->hit($without, $method, $url)->getStatusCode(), "{$name} phải chặn khi thiếu {$permission}");
        }
    }

    public function test_default_role_permission_matrix(): void
    {
        $this->assertTrue($this->director->can('view-insurance'));
        foreach (['manage-insurance', 'edit-insurance-settings', 'export-insurance', 'upload-c12'] as $permission) {
            $this->assertFalse($this->director->can($permission), "director không có {$permission}");
            $this->assertTrue($this->hr->can($permission));
            $this->assertTrue($this->admin->can($permission));
            $this->assertFalse($this->manager->can($permission));
            $this->assertFalse($this->staff->can($permission));
        }
        $this->assertFalse($this->manager->can('view-insurance'));
        $this->assertFalse($this->staff->can('view-insurance'));
    }

    public function test_branch_director_sees_only_own_branch_and_cannot_open_another_branch(): void
    {
        $a = $this->employeeIn($this->branchA);
        $b = $this->employeeIn($this->branchB);
        $this->manualPeriod($this->branchA, '2026-11', [$a->id => [true, 5000000]]);
        $this->manualPeriod($this->branchB, '2026-11', [$b->id => [true, 5000000]]);
        $recordB = InsuranceC12Record::create(['branch_id' => $this->branchB->id, 'period_start' => '2026-11-01', 'headcount' => 1, 'file_path' => 'insurance/c12/b.pdf', 'file_name' => 'b.pdf']);
        Storage::disk('local')->put('insurance/c12/b.pdf', 'pdf');
        InsuranceC12Record::create(['branch_id' => $this->branchA->id, 'period_start' => '2026-11-01', 'headcount' => 1, 'unit_code' => 'ONLY-A']);

        $html = $this->actingAs($this->director)->get(route('insurance.index', ['month' => '2026-11', 'branch' => $this->branchB->id]))->assertOk()->getContent();
        $this->assertStringContainsString($a->name, $html);
        $this->assertStringNotContainsString($b->name, $html);

        $c12 = $this->actingAs($this->director)->get(route('insurance.c12.index', ['branch' => $this->branchB->id]))->assertOk()->getContent();
        $this->assertStringContainsString('ONLY-A', $c12);
        $this->assertStringNotContainsString('Chi nhánh B', $c12);
        $this->actingAs($this->director)->get(route('insurance.c12.download', $recordB))->assertForbidden();
        $this->actingAs($this->directorB)->get(route('insurance.c12.download', $recordB))->assertOk();
    }

    public function test_scoped_user_with_write_permissions_cannot_act_on_another_branch(): void
    {
        $scoped = $this->userWith(['view-insurance', 'manage-insurance', 'upload-c12', 'edit-insurance-settings', 'export-insurance'], false);
        $this->employeeIn($this->branchA); // chỉ để chắc chắn có dữ liệu
        $this->inBranch($scoped, $this->branchA);
        $eB = $this->employeeIn($this->branchB);
        $changeB = InsuranceChangeReport::create(['branch_id' => $this->branchB->id, 'employee_id' => $eB->id, 'period_start' => '2026-11-01', 'change_type' => 'new']);
        $recordB = InsuranceC12Record::create(['branch_id' => $this->branchB->id, 'period_start' => '2026-11-01', 'headcount' => 1]);

        $this->actingAs($scoped)->post(route('insurance.changes.report', $changeB))->assertForbidden();
        $this->assertNull($changeB->fresh()->reported_at);
        $this->actingAs($scoped)->put(route('insurance.c12.update', $recordB), ['headcount' => 5, 'insured_salary_fund' => 0, 'amount_due' => 0, 'prior_balance' => 0, 'late_interest' => 0])->assertForbidden();
        $this->assertSame(1, $recordB->fresh()->headcount);
        $this->actingAs($scoped)->post(route('insurance.c12.store'), ['branch_id' => $this->branchB->id, 'month' => '2026-10', 'headcount' => 1, 'insured_salary_fund' => 0, 'amount_due' => 0,
            'prior_balance' => 0, 'late_interest' => 0, 'file' => UploadedFile::fake()->create('c.pdf', 10, 'application/pdf')])->assertForbidden();
        $this->actingAs($scoped)->put(route('insurance.settings.update', $this->branchB), ['pay_in_lieu_mode' => 'none'])->assertForbidden();
        $this->assertSame(1, InsuranceC12Record::count());

        // Chi nhánh của chính họ thì được.
        $this->actingAs($scoped)->put(route('insurance.settings.update', $this->branchA), ['pay_in_lieu_mode' => 'none', 'unit_code' => 'A1'])->assertSessionHasNoErrors();
        $this->assertSame('A1', InsuranceUnitSetting::where('branch_id', $this->branchA->id)->value('unit_code'));
    }

    public function test_user_with_only_edit_insurance_settings_can_edit_insurance_parameters_but_not_others(): void
    {
        $user = $this->userWith(['edit-insurance-settings']);
        $this->assertFalse($user->can('edit-payroll-settings'));
        $form = fn (array $o = []) => $o + ['effective_from' => '2026-05-01', 'legal_basis' => 'Căn cứ thử nghiệm', 'value' => '100', '_modal' => 'create-payroll-parameter'];

        // Tạo: insurance.* được, pit.* và region.* bị chặn.
        $this->actingAs($user)->post(route('payroll-parameters.store'), $form(['key' => 'insurance.reference_salary', 'value' => '2000000']))->assertSessionHasNoErrors();
        $insurance = PayrollParameter::where('key', 'insurance.reference_salary')->where('effective_from', '2026-05-01')->firstOrFail();
        $this->assertNull($insurance->verified_at);
        $this->actingAs($user)->post(route('payroll-parameters.store'), $form(['key' => 'pit.personal_deduction']))->assertForbidden();
        $this->actingAs($user)->post(route('payroll-parameters.store'), $form(['key' => 'region.minimum_wage', 'value_map' => ['I' => '1', 'II' => '1', 'III' => '1', 'IV' => '1']]))->assertForbidden();
        $this->assertSame(0, PayrollParameter::where('key', 'like', 'pit.%')->orWhere('key', 'like', 'region.%')->count());

        // Sửa.
        $this->actingAs($user)->put(route('payroll-parameters.update', $insurance), ['effective_from' => '2026-05-01', 'legal_basis' => 'Đã sửa', 'value' => '2100000'])->assertSessionHasNoErrors();
        $this->assertSame('Đã sửa', $insurance->fresh()->legal_basis);
        $pit = PayrollParameter::create(['key' => 'pit.personal_deduction', 'branch_id' => null, 'value' => 1, 'effective_from' => '2026-02-01', 'legal_basis' => 'x']);
        $region = PayrollParameter::create(['key' => 'region.minimum_wage', 'branch_id' => null, 'value' => ['I' => 1, 'II' => 1, 'III' => 1, 'IV' => 1], 'effective_from' => '2026-02-01', 'legal_basis' => 'x']);
        foreach ([$pit, $region] as $other) {
            $this->actingAs($user)->put(route('payroll-parameters.update', $other), ['effective_from' => '2026-02-01', 'legal_basis' => 'Tấn công', 'value' => '9'])->assertForbidden();
            $this->actingAs($user)->delete(route('payroll-parameters.destroy', $other))->assertForbidden();
            $this->assertNotNull($other->fresh());
            $this->assertSame('x', $other->fresh()->legal_basis);
        }
        // Không xác nhận được (cần quyền riêng).
        $this->actingAs($user)->post(route('payroll-parameters.verify', $insurance), ['confirm' => 1])->assertForbidden();
        // Xoá phiên bản insurance.* chưa xác nhận.
        $this->actingAs($user)->delete(route('payroll-parameters.destroy', $insurance))->assertRedirect();
        $this->assertNull(PayrollParameter::find($insurance->id));
    }

    public function test_user_without_either_edit_permission_cannot_touch_parameters(): void
    {
        $user = $this->userWith(['view-insurance']);
        $this->actingAs($user)->post(route('payroll-parameters.store'), ['key' => 'insurance.reference_salary', 'effective_from' => '2026-05-01', 'legal_basis' => 'x', 'value' => '1'])->assertForbidden();
        $this->actingAs($this->manager)->post(route('payroll-parameters.store'), ['key' => 'insurance.reference_salary', 'effective_from' => '2026-05-01', 'legal_basis' => 'x', 'value' => '1'])->assertForbidden();
        auth()->logout();
        $this->post(route('payroll-parameters.store'), [])->assertRedirect(route('login'));
    }

    public function test_pages_render_with_no_store_header_and_unverified_banner(): void
    {
        $this->lockedPeriod(2);
        $this->tolerance();
        foreach (['list', 'changes', 'funds', 'skipped'] as $tab) {
            $response = $this->actingAs($this->hr)->get(route('insurance.index', ['tab' => $tab, 'month' => '2026-11']))->assertOk();
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'), $tab);
        }
        $this->assertStringContainsString('no-store', $this->actingAs($this->hr)->get(route('insurance.c12.index'))->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $this->actingAs($this->hr)->get(route('insurance.settings.index'))->headers->get('Cache-Control'));

        $this->actingAs($this->hr)->get(route('insurance.index', ['month' => '2026-11']))->assertDontSee('data-payroll-unverified-banner', false);
        PayrollParameter::query()->where('key', 'like', 'insurance.%')->update(['verified_at' => null]);
        $this->actingAs($this->hr)->get(route('insurance.index', ['month' => '2026-11']))->assertSee('data-payroll-unverified-banner', false);
        $this->actingAs($this->hr)->get(route('insurance.settings.index'))->assertOk()->assertSee('data-payroll-unverified-banner', false)->assertSee('Mức lương cơ sở');
    }

    public function test_settings_page_lists_only_insurance_parameters_and_unit_update_is_logged(): void
    {
        $this->seedParams();
        $html = $this->actingAs($this->hr)->get(route('insurance.settings.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Tỷ lệ doanh nghiệp đóng', $html);
        $this->assertStringNotContainsString('Giảm trừ gia cảnh', $html);
        $this->assertStringNotContainsString('Lương tối thiểu tháng theo vùng', $html);

        $this->actingAs($this->hr)->put(route('insurance.settings.update', $this->branchA), ['unit_code' => 'DV01', 'agency_name' => 'BHXH quận X', 'pay_in_lieu_mode' => 'add_to_salary',
            'payment_due_day' => 20, 'note' => 'ghi chú'])->assertSessionHasNoErrors();
        $setting = InsuranceUnitSetting::where('branch_id', $this->branchA->id)->firstOrFail();
        $this->assertSame('add_to_salary', $setting->pay_in_lieu_mode);
        $this->assertSame(20, $setting->payment_due_day);
        $log = Activity::where('log_name', 'insurance')->where('description', 'updated_insurance_unit')->firstOrFail();
        $this->assertSame($this->branchA->id, (int) $log->properties['branch_id']);
        $this->actingAs($this->hr)->put(route('insurance.settings.update', $this->branchA), ['pay_in_lieu_mode' => 'bad', 'payment_due_day' => 40])->assertSessionHasErrors(['pay_in_lieu_mode', 'payment_due_day']);
    }

    public function test_menu_shows_insurance_only_to_people_with_view_permission(): void
    {
        $this->actingAs($this->hr)->get(route('hr-dashboard.index'))->assertOk()->assertSee(route('insurance.index'), false);
        $this->actingAs($this->manager)->get(route('dashboard'))->assertOk()->assertDontSee(route('insurance.index'), false);
    }

    public function test_export_is_numeric_safe_and_logged_without_amounts(): void
    {
        $e = $this->emp(['name' => '=HYPERLINK("http://x")']);
        $this->manualPeriod($this->branchA, '2026-11', [$e->id => [true, 5000000]]);

        $response = $this->actingAs($this->hr)->get(route('insurance.export', ['month' => '2026-11', 'branch' => $this->branchA->id]))->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        \PhpOffice\PhpSpreadsheet\Cell\Cell::setValueBinder(new \PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder);
        $file = tempnam(sys_get_temp_dir(), 'ins').'.xlsx';
        file_put_contents($file, $response->streamedContent() ?: $response->baseResponse->getFile()->getContent());
        $sheet = IOFactory::load($file)->getActiveSheet();
        @unlink($file);

        $this->assertSame("'=HYPERLINK(\"http://x\")", (string) $sheet->getCell('C2')->getValue());
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('E2')->getDataType());
        $this->assertSame(5000000, (int) $sheet->getCell('E2')->getValue());
        $log = Activity::where('description', 'exported_insurance_list')->firstOrFail();
        $this->assertSame($this->branchA->id, (int) $log->properties['branch_id']);
        $this->assertSame(1, (int) $log->properties['rows']);
    }

    public function test_export_for_scoped_director_is_forbidden_without_export_permission(): void
    {
        $this->actingAs($this->director)->get(route('insurance.export'))->assertForbidden();
    }

    public function test_index_query_count_does_not_grow_with_employees(): void
    {
        $count = function (int $n): int {
            $period = $this->manualPeriod($this->branchA, '2026-11', []);
            for ($i = 0; $i < $n; $i++) {
                $e = $this->employeeIn($this->branchA);
                $this->line($period, $e->id, true, 5000000);
                InsuranceChangeReport::create(['branch_id' => $this->branchA->id, 'employee_id' => $e->id, 'period_start' => '2026-11-01', 'change_type' => 'new']);
            }
            $this->actingAs($this->hr);
            $this->get(route('insurance.index', ['month' => '2026-11'])); // làm nóng cache quyền
            $queries = [];
            foreach (['list', 'changes', 'funds', 'skipped'] as $tab) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $this->get(route('insurance.index', ['tab' => $tab, 'month' => '2026-11']))->assertOk();
                $queries[$tab] = count(DB::getQueryLog());
                DB::disableQueryLog();
            }

            return array_sum($queries);
        };
        $small = $count(3);
        $large = $count(25);

        $this->assertLessThanOrEqual($small, $large, "3 NV: {$small} query, 28 NV: {$large} query");
        $this->assertSame(28, InsuranceMonthlyLine::count());
    }
}
