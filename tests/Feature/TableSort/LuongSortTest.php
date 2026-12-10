<?php

namespace Tests\Feature\TableSort;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetHandoverDocument;
use App\Models\InsuranceC12Record;
use App\Models\PayrollPayoutBatch;
use App\Models\PayrollPeriod;
use App\Models\PayrollStaffingSheet;
use App\Models\User;
use Database\Seeders\AssetPermissionsSeeder;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Insurance\InsuranceTestCase;

/** Sort từng cột phía server cho nhóm Lương / Bảo hiểm / Tài sản (?sort=<khoá>&dir=asc|desc). */
class LuongSortTest extends InsuranceTestCase
{
    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AssetPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->viewer = $this->userWith(['view-payroll', 'view-payroll-staffing', 'view-payouts', 'send-payslips', 'view-insurance', 'view-assets']);
    }

    private function fetch(string $route, string $query = '', array $params = [])
    {
        return $this->actingAs($this->viewer)->get(route($route, $params).$query);
    }

    /** Gọi từng khoá sort theo cả hai chiều + khoá lạ: đều phải 200. */
    private function assertAllKeysOk(string $route, array $keys, array $params = [], string $extra = ''): void
    {
        foreach ($keys as $key) {
            foreach (['asc', 'desc'] as $dir) {
                $this->fetch($route, "?sort={$key}&dir={$dir}{$extra}", $params)->assertOk();
            }
        }
        $this->fetch($route, '?sort=zzz&dir=sideways'.$extra, $params)->assertOk();
        $this->fetch($route, '?sort=id;drop table x'.$extra, $params)->assertOk();
    }

    private function period(\App\Models\Branch $branch, string $month, array $totals = []): PayrollPeriod
    {
        $period = $this->manualPeriod($branch, $month, []);
        $period->update(['totals' => $totals ?: null]);

        return $period->refresh();
    }

    public function test_payroll_index_sorts_all_columns_and_orders_numerically(): void
    {
        $nine = $this->period($this->branchA, '2026-09', ['headcount' => 9, 'net' => 9, 'total_cost' => 9]);
        $ten = $this->period($this->branchB, '2026-10', ['headcount' => 10, 'net' => 10, 'total_cost' => 10]);
        $this->period($this->branchA, '2026-08', ['headcount' => 100, 'net' => 100, 'total_cost' => 100]);

        $this->assertAllKeysOk('payroll.index', ['month', 'branch', 'status', 'headcount', 'net', 'total_cost']);

        $ids = fn (string $q) => $this->fetch('payroll.index', $q)->assertOk()->viewData('periods')->pluck('id')->all();
        $this->assertSame([$nine->id, $ten->id], array_slice($ids('?sort=net&dir=asc'), 0, 2), 'số, không phải chuỗi: 9 < 10 < 100');
        $this->assertSame($ten->id, $ids('?sort=net&dir=desc')[1]);
        $this->assertSame($ten->id, $ids('?sort=month&dir=desc')[0]);
        $this->assertSame($ids(''), $ids('?sort=zzz'), 'khoá lạ giữ thứ tự mặc định');
    }

    public function test_payroll_sort_header_keeps_filters_and_flips_direction(): void
    {
        $this->period($this->branchA, '2026-09');
        $html = $this->fetch('payroll.index', '?status=approved&sort=branch&dir=asc')->assertOk()->getContent();

        $this->assertStringContainsString('aria-sort="ascending"', $html);
        $this->assertMatchesRegularExpression('/href="[^"]*status=approved[^"]*sort=branch[^"]*dir=desc/', html_entity_decode($html));
    }

    public function test_payroll_staffing_index_sorts_all_columns(): void
    {
        PayrollStaffingSheet::create(['branch_id' => $this->branchA->id, 'period_start' => '2026-09-01', 'status' => 'draft', 'source' => 'manual', 'due_on' => '2026-09-05']);
        PayrollStaffingSheet::create(['branch_id' => $this->branchB->id, 'period_start' => '2026-10-01', 'status' => 'approved', 'source' => 'contracts', 'due_on' => '2026-10-05']);

        $this->assertAllKeysOk('payroll-staffing.index', ['month', 'branch', 'status', 'lines_count', 'due_on', 'source']);

        $due = fn (string $q) => $this->fetch('payroll-staffing.index', $q)->assertOk()->viewData('sheets')->pluck('due_on')->map->toDateString()->all();
        $this->assertSame(['2026-09-05', '2026-10-05'], $due('?sort=due_on&dir=asc'));
        $this->assertSame(['2026-10-05', '2026-09-05'], $due('?sort=due_on&dir=desc'));
    }

    public function test_payouts_index_sorts_all_columns_and_orders_by_amount(): void
    {
        $period = $this->period($this->branchA, '2026-09');
        $small = PayrollPayoutBatch::create(['period_id' => $period->id, 'branch_id' => $this->branchA->id, 'code' => 'PB-1', 'type' => 'bank', 'status' => 'draft', 'total_amount' => 1000, 'person_count' => 1]);
        $big = PayrollPayoutBatch::create(['period_id' => $period->id, 'branch_id' => $this->branchA->id, 'code' => 'PB-2', 'type' => 'cash', 'status' => 'paid', 'total_amount' => 5000, 'person_count' => 3]);

        $this->assertAllKeysOk('payouts.index', ['code', 'month', 'branch', 'type', 'status', 'person_count', 'total_amount']);

        $ids = fn (string $q) => $this->fetch('payouts.index', $q)->assertOk()->viewData('batches')->pluck('id')->all();
        $this->assertSame([$small->id, $big->id], $ids('?sort=total_amount&dir=asc'));
        $this->assertSame([$big->id, $small->id], $ids('?sort=total_amount&dir=desc'));
        $this->assertSame([$big->id, $small->id], $ids(''), 'mặc định id giảm dần');
    }

    public function test_payslips_index_sorts_all_columns(): void
    {
        $this->period($this->branchA, '2026-09');
        $this->period($this->branchB, '2026-10');

        $this->assertAllKeysOk('payslips.index', ['month', 'branch', 'published_count', 'emailed_count', 'viewed_count', 'email_failed_count']);

        $months = fn (string $q) => $this->fetch('payslips.index', $q)->assertOk()->viewData('periods')->pluck('branch_id')->all();
        $this->assertSame([$this->branchA->id, $this->branchB->id], $months('?sort=branch&dir=asc'));
        $this->assertSame([$this->branchB->id, $this->branchA->id], $months('?sort=branch&dir=desc'));
    }

    public function test_insurance_c12_index_sorts_all_columns(): void
    {
        $low = InsuranceC12Record::create(['branch_id' => $this->branchA->id, 'period_start' => '2026-09-01', 'headcount' => 2, 'insured_salary_fund' => 100, 'amount_due' => 10, 'prior_balance' => 0, 'late_interest' => 0]);
        $debt = InsuranceC12Record::create(['branch_id' => $this->branchB->id, 'period_start' => '2026-10-01', 'headcount' => 5, 'insured_salary_fund' => 900, 'amount_due' => 90, 'prior_balance' => -5, 'late_interest' => 0]);

        $this->assertAllKeysOk('insurance.c12.index', ['month', 'branch', 'headcount', 'insured_salary_fund', 'amount_due', 'match_status', 'debt']);

        $ids = fn (string $q) => $this->fetch('insurance.c12.index', $q)->assertOk()->viewData('records')->pluck('id')->all();
        $this->assertSame([$low->id, $debt->id], $ids('?sort=amount_due&dir=asc'));
        $this->assertSame([$debt->id, $low->id], $ids('?sort=debt&dir=desc'));
    }

    public function test_insurance_list_tab_sorts_all_columns_and_orders_by_employee_name(): void
    {
        $zed = $this->emp(['name' => 'Zed']);
        $amy = $this->emp(['name' => 'Amy']);
        $this->manualPeriod($this->branchA, '2026-11', [$zed->id => [1, 5000000], $amy->id => [1, 9000000]]);
        $extra = '&month=2026-11&tab=list';

        $this->assertAllKeysOk('insurance.index', ['employee', 'branch', 'insured_salary', 'base_social', 'employee_total', 'employer_total', 'total', 'change_type'], [], $extra);

        $names = fn (string $q) => $this->fetch('insurance.index', $q)->assertOk()->viewData('lines')->pluck('employee_id')->all();
        $this->assertSame([$amy->id, $zed->id], $names('?sort=employee&dir=asc'.$extra));
        $this->assertSame([$amy->id, $zed->id], $names('?sort=insured_salary&dir=desc'.$extra));
        $this->assertSame([$zed->id, $amy->id], $names('?sort=insured_salary&dir=asc'.$extra));
    }

    public function test_assets_list_and_documents_tabs_sort_all_columns(): void
    {
        $cheap = Asset::create(['code' => 'A-1', 'name' => 'Cheap', 'asset_category_id' => AssetCategory::create(['name' => 'Zeta', 'type' => 'physical', 'is_active' => true])->id,
            'type' => 'physical', 'branch_id' => $this->branchA->id, 'original_value' => 1000, 'status' => 'stock']);
        $dear = Asset::create(['code' => 'A-2', 'name' => 'Dear', 'asset_category_id' => AssetCategory::create(['name' => 'Alpha', 'type' => 'physical', 'is_active' => true])->id,
            'type' => 'physical', 'branch_id' => $this->branchB->id, 'original_value' => 9000, 'status' => 'in_use']);

        $cols = 'cols[]=category&cols[]=branch&cols[]=serial_no&cols[]=purchase_date&cols[]=original_value&cols[]=residual&cols[]=status&cols[]=holder&cols[]=condition&cols[]=vendor&cols[]=renewal';
        $this->assertAllKeysOk('assets.index', ['code', 'category', 'branch', 'serial_no', 'purchase_date', 'original_value', 'status', 'condition', 'vendor', 'renewal'], [], '&'.$cols);

        $ids = fn (string $q) => $this->fetch('assets.index', $q)->assertOk()->viewData('assets')->pluck('id')->all();
        $this->assertSame([$cheap->id, $dear->id], $ids(''), 'mặc định theo mã');
        $this->assertSame([$dear->id, $cheap->id], $ids('?sort=original_value&dir=desc'));
        $this->assertSame([$dear->id, $cheap->id], $ids('?sort=category&dir=asc'), 'Alpha trước Zeta');

        $employee = $this->emp(['name' => 'Bob']);
        AssetHandoverDocument::create(['doc_no' => 'BG-1', 'kind' => 'handover', 'employee_id' => $employee->id, 'branch_id' => $this->branchA->id, 'issued_on' => '2026-11-01']);
        AssetHandoverDocument::create(['doc_no' => 'BG-2', 'kind' => 'return', 'employee_id' => $employee->id, 'branch_id' => $this->branchB->id, 'issued_on' => '2026-11-05']);
        $this->assertAllKeysOk('assets.index', ['doc_no', 'kind', 'employee', 'branch', 'issued_on', 'items_count'], [], '&tab=documents');

        $docs = fn (string $q) => $this->fetch('assets.index', $q)->assertOk()->viewData('documents')->pluck('doc_no')->all();
        $this->assertSame(['BG-1', 'BG-2'], $docs('?tab=documents&sort=issued_on&dir=asc'));
        $this->assertSame(['BG-2', 'BG-1'], $docs('?tab=documents&sort=doc_no&dir=desc'));
    }
}
