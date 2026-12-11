<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\EmployeeProfile;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\PayrollPeriod;
use App\Models\PayrollStaffingSheet;
use App\Models\Team;
use App\Models\User;
use App\Services\Hr\HrDashboardService;
use Carbon\Carbon;
use Database\Seeders\HrDashboardPermissionSeeder;
use Database\Seeders\PayrollPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Unit\HrInbox\InboxTestCase;

/** "Hôm nay" cố định = Thứ Tư 2026-11-18 (xem InboxTestCase). */
class HrDashboardTest extends InboxTestCase
{
    private User $hr;

    private User $manager;

    private User $staff;

    private Branch $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(HrDashboardPermissionSeeder::class);

        $this->hr = User::factory()->create();
        $this->hr->assignRole('hr');
        $this->manager = User::factory()->create();
        $this->manager->assignRole('manager');
        $this->grantHrAccess($this->manager);
        $this->emp(['user_id' => $this->manager->id, 'name' => 'Quản Lý Chi Nhánh A']);
        $this->staff = User::factory()->create();
        $this->staff->assignRole('staff');

        $this->other = Branch::create(['name' => 'Branch B', 'code' => 'BB', 'is_active' => true]);
        $otherTeam = Team::create(['branch_id' => $this->other->id, 'name' => 'Team B', 'code' => 'TB', 'is_active' => true, 'is_office' => true]);
        $this->emp(['branch_id' => $this->other->id, 'team_id' => $otherTeam->id, 'name' => 'Người Ở Chi Nhánh B']);
    }

    private function page(array $query = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->get(route('hr-dashboard.index', $query));
    }

    private function data(?User $as = null, ?string $month = '2026-11'): array
    {
        $this->actingAs($as ?? $this->admin);

        return app(HrDashboardService::class)->build($as ?? $this->admin, $month);
    }

    public function test_page_renders_for_admin_and_hr(): void
    {
        foreach ([$this->admin, $this->hr] as $user) {
            $this->page([], $user)->assertOk()->assertSee('Bảng điều hành nhân sự')
                ->assertSee('Lịch đi làm')->assertSee('Sự kiện cần chú ý')->assertSee('Việc cần xử lý gấp')
                ->assertDontSee('id="hrd-panel-team"', false)->assertDontSee('>Định biên<', false);
        }
    }

    public function test_manager_only_sees_own_branch(): void
    {
        $this->page([], $this->manager)->assertOk()->assertDontSee('Người Ở Chi Nhánh B');
        $this->page(['branch_id' => $this->other->id], $this->manager)->assertOk()->assertDontSee('Người Ở Chi Nhánh B');
    }

    public function test_staff_gets_403_and_guest_is_redirected(): void
    {
        $this->page([], $this->staff)->assertForbidden();
        auth()->logout();
        $this->get(route('hr-dashboard.index'))->assertRedirect(route('login'));
    }

    private function payrollPeriod(Branch $branch, string $month, string $status, int $cost, bool $unverified = false): PayrollPeriod
    {
        $sheet = PayrollStaffingSheet::create(['branch_id' => $branch->id, 'period_start' => $month.'-01', 'status' => 'approved', 'source' => 'manual']);

        return PayrollPeriod::create(['branch_id' => $branch->id, 'period_start' => $month.'-01', 'period_end' => Carbon::parse($month.'-01')->endOfMonth()->toDateString(),
            'staffing_sheet_id' => $sheet->id, 'status' => $status, 'uses_unverified_parameters' => $unverified,
            'totals' => ['headcount' => 4, 'total_cost' => $cost, 'base_pay' => $cost / 2, 'allowance_total' => $cost / 4, 'kpi' => 0, 'bonus' => 0, 'insurance_employer' => $cost / 4, 'union_fund' => 0]]);
    }

    public function test_demo_payroll_seeder_is_idempotent_and_keeps_existing_periods(): void
    {
        $existing = $this->payrollPeriod($this->branch, '2026-10', 'locked', 8765432);
        $this->seed(\Database\Seeders\HrDashboardPayrollDemoSeeder::class);
        $this->seed(\Database\Seeders\HrDashboardPayrollDemoSeeder::class);

        $demoBranch = Branch::where('code', 'HR-PAY-DEMO')->firstOrFail();
        $this->assertSame(3, PayrollPeriod::where('branch_id', $demoBranch->id)->count());
        $this->assertSame(8765432, $existing->fresh()->totals['total_cost']);
    }

    public function test_payroll_block_is_hidden_without_permission_and_maternity_badge_never_shows(): void
    {
        $this->seed(PayrollPermissionsSeeder::class);
        $this->payrollPeriod($this->branch, '2026-10', 'locked', 8765432);

        $this->page([], $this->manager)->assertOk()->assertDontSee('Quỹ lương')->assertDontSee('8.765.432')->assertDontSee('Thai sản');
        $this->page()->assertOk()->assertSee('Quỹ lương')->assertDontSee('Thai sản');
    }

    public function test_payroll_block_shows_empty_state_without_frozen_periods(): void
    {
        $this->seed(PayrollPermissionsSeeder::class);
        $this->payrollPeriod($this->branch, '2026-11', 'open', 5555555);

        $this->page()->assertOk()->assertSee('Quỹ lương')->assertSee('Chưa có bảng lương đã chốt')->assertDontSee('5.555.555');
    }

    public function test_payroll_block_sums_locked_periods_and_ignores_open_ones(): void
    {
        $this->seed(PayrollPermissionsSeeder::class);
        $this->payrollPeriod($this->branch, '2026-09', 'approved', 10000000);
        $this->payrollPeriod($this->branch, '2026-10', 'locked', 12000000, true);
        $this->payrollPeriod($this->other, '2026-10', 'paid', 3000000);
        $this->payrollPeriod($this->branch, '2026-11', 'open', 99000000);

        $data = $this->data()['payroll'];

        $this->assertSame(['2026-09', '2026-10'], array_column($data['months'], 'month'));
        $this->assertSame(10000000, $data['months'][0]['total_cost']);
        $this->assertSame(15000000, $data['months'][1]['total_cost']);
        $this->assertSame(50.0, $data['months'][1]['change_pct']);
        $this->assertTrue($data['has_unverified']);
        $this->page()->assertSee('Có kỳ dùng tham số chưa xác nhận')->assertDontSee('99.000.000');
    }

    public function test_director_does_not_see_other_branch_payroll_totals(): void
    {
        $this->seed(PayrollPermissionsSeeder::class);
        $director = User::factory()->create();
        $director->assignRole('director');
        $this->emp(['user_id' => $director->id]);
        $this->payrollPeriod($this->branch, '2026-10', 'locked', 12000000);
        $this->payrollPeriod($this->other, '2026-10', 'locked', 3456789);

        $data = $this->data($director)['payroll'];

        $this->assertSame(12000000, $data['months'][0]['total_cost']);
        $this->page([], $director)->assertOk()->assertSee('12.000.000')->assertDontSee('3.456.789');
    }

    public function test_kpis_count_joined_and_resigned_in_month(): void
    {
        $this->emp(['joined_at' => '2026-11-03']);
        $this->emp(['joined_at' => '2026-11-30']);
        $this->emp(['joined_at' => '2026-12-01']);
        $this->emp(['joined_at' => '2026-10-31']);
        $this->emp(['is_active' => false, 'resigned_on' => '2026-11-15']);
        $this->emp(['is_active' => false, 'resigned_on' => '2026-10-15']);
        $this->emp(['employment_type' => 'probation', 'joined_at' => '2026-11-10']);

        $k = $this->data()['kpis'];
        $this->assertSame(2 + 1, $k['joined']);
        $this->assertSame(1, $k['resigned']);
        $this->assertSame(1, $k['probation']);
        // 2 sẵn có (manager + người chi nhánh B) + 4 mới đang làm + 1 thử việc; 2 nghỉ việc không tính
        $this->assertSame(2 + 4 + 1, $k['active']);

        $oct = $this->data(null, '2026-10')['kpis'];
        $this->assertSame(1, $oct['joined']);
        $this->assertSame(1, $oct['resigned']);
    }

    public function test_metric_pages_match_selected_month_branch_and_counts(): void
    {
        foreach (['view-employees', 'view-document-compliance'] as $permission) {
            \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
            $this->admin->givePermissionTo($permission);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->emp(['name' => 'Vào tháng này', 'joined_at' => '2026-11-03']);
        $this->emp(['name' => 'Vào tháng khác', 'joined_at' => '2026-10-03']);
        $this->emp(['name' => 'Thử việc mẫu', 'employment_type' => 'probation']);
        $this->emp(['name' => 'Đã nghỉ tháng này', 'is_active' => false, 'resigned_on' => '2026-11-10']);

        $this->actingAs($this->admin)->get(route('hr-dashboard.metric', ['metric' => 'joined', 'month' => '2026-11', 'branch_id' => $this->branch->id]))
            ->assertOk()->assertSee('Vào tháng này')->assertDontSee('Vào tháng khác')->assertDontSee('Người Ở Chi Nhánh B');
        $this->get(route('hr-dashboard.metric', ['metric' => 'resigned', 'month' => '2026-11']))
            ->assertOk()->assertSee('Đã nghỉ tháng này')->assertDontSee('Thử việc mẫu');
        $this->get(route('hr-dashboard.metric', ['metric' => 'probation']))->assertOk()->assertSee('Thử việc mẫu');
        $this->get(route('hr-dashboard.metric', ['metric' => 'docs']))->assertOk()->assertDontSee('Đã nghỉ tháng này');
        $this->get(route('hr-dashboard.metric', ['metric' => 'invalid']))->assertNotFound();
    }

    public function test_metric_details_require_employee_permissions(): void
    {
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('view-hr-dashboard');
        $this->actingAs($viewer)->get(route('hr-dashboard.metric', ['metric' => 'joined']))->assertForbidden();
    }

    public function test_calendar_counts_late_overtime_holiday_and_leave_per_day(): void
    {
        $a = $this->emp();
        $b = $this->emp();
        $log = fn ($e, $date, $late, $ot) => AttendanceLog::create(['employee_id' => $e->id, 'work_date' => $date, 'late_minutes' => $late, 'overtime_hours' => $ot]);
        $log($a, '2026-11-10', 15, 1.5);
        $log($b, '2026-11-10', 0, 2);
        $log($a, '2026-11-11', 5, 0);
        $outside = $this->emp(['branch_id' => $this->other->id]);
        $log($outside, '2026-11-10', 30, 4);
        Holiday::create(['date' => '2026-11-20', 'name' => 'Ngày Nhà Giáo', 'applies_to_all' => true, 'is_paid' => true, 'is_active' => true]);
        LeaveRequest::create(['code' => 'L1', 'employee_id' => $a->id, 'date_from' => '2026-11-25', 'date_to' => '2026-11-27', 'type' => 'annual', 'reason' => 'x', 'status' => 'approved']);
        LeaveRequest::create(['code' => 'L2', 'employee_id' => $b->id, 'date_from' => '2026-11-26', 'date_to' => '2026-12-02', 'type' => 'annual', 'reason' => 'x', 'status' => 'approved']);
        LeaveRequest::create(['code' => 'L3', 'employee_id' => $b->id, 'date_from' => '2026-11-12', 'date_to' => '2026-11-12', 'type' => 'annual', 'reason' => 'x', 'status' => 'pending']);
        EmployeeProfile::create(['employee_id' => $a->id, 'date_of_birth' => '1990-11-22']);

        // manager chỉ thấy chi nhánh A nên log của chi nhánh B không được tính
        $days = collect($this->data($this->manager)['calendar']['days'])->keyBy('date');
        $this->assertSame(1, $days['2026-11-10']['late']);
        $this->assertSame(3.5, (float) $days['2026-11-10']['ot']);
        $this->assertSame(1, $days['2026-11-11']['late']);
        $this->assertSame('Ngày Nhà Giáo', $days['2026-11-20']['holiday']);
        $this->assertTrue($days['2026-11-14']['weekend']);
        $this->assertSame(1, $days['2026-11-25']['leave']);
        $this->assertSame(2, $days['2026-11-26']['leave']);
        $this->assertSame(2, $days['2026-11-27']['leave']);
        $this->assertSame(1, $days['2026-11-30']['leave']);
        $this->assertSame(0, $days['2026-11-12']['leave']);
        $this->assertSame(['Nhân viên 3'], $days['2026-11-22']['birthdays']);

        $stats = $this->data($this->manager)['calendar']['stats'];
        $this->assertSame(2, $stats['late']);
        $this->assertSame(3.5, (float) $stats['ot']);
        $this->assertSame(8, $stats['leave']);
        $this->assertSame(33, $stats['on_time_percent']);

        $this->page()->assertOk()->assertSee('Ngày Nhà Giáo', false);
    }

    public function test_events_group_inbox_tasks_with_filter_links(): void
    {
        $e = $this->emp();
        $this->contract($e, ['ends_on' => '2026-11-25']);
        $old = $this->emp();
        $this->contract($old, ['ends_on' => '2026-11-01']);
        EmployeeProfile::create(['employee_id' => $e->id, 'date_of_birth' => '1990-11-20']);

        $groups = collect($this->data()['events']['groups'])->keyBy('key');
        $this->assertSame(1, $groups['contract']['count']);
        $this->assertGreaterThanOrEqual(1, $groups['overdue']['count']);
        $this->assertSame(1, $groups['birthday']['count']);

        $this->actingAs($this->admin)->get(route('hr-dashboard.events'))->assertOk()->assertSee('group=overdue', false)
            ->assertSee('Quá hạn (', false)->assertSee('Quá 17 ngày');
        // Lọc theo nhóm: chỉ còn mục của nhóm đó trong danh sách
        $this->actingAs($this->admin)->get(route('hr-dashboard.events', ['group' => 'birthday']))->assertOk()->assertSee('Trong 7 ngày (', false);
        $birthdayEvents = app(HrDashboardService::class)->build($this->admin, '2026-11', null, 30, 'birthday')['events'];
        $this->assertCount(1, collect($birthdayEvents['buckets'])->flatMap(fn ($bucket) => $bucket['items']));
        $this->assertSame(30, $this->data()['range']);
    }

    public function test_all_matching_events_and_urgent_tasks_are_available(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->contract($this->emp(), ['ends_on' => '2026-11-01']);
        }

        $data = $this->data();
        $events = collect($data['events']['buckets'])->flatMap(fn ($bucket) => $bucket['items']);

        $this->assertGreaterThanOrEqual(12, $events->count());
        $this->assertSame(0, $data['events']['more']);
        $this->assertSame($data['urgentTotal'], $data['urgent']->count());
        $this->page()->assertOk()->assertSee('hr-dashboard/urgent', false)->assertDontSee('role="tabpanel"', false);
        $this->get(route('hr-dashboard.urgent'))->assertOk()->assertSee('id="hrd-urgent"', false);
    }

    public function test_kpis_count_monthly_movement_and_roster_keys_are_gone(): void
    {
        $this->emp(['joined_at' => '2026-11-05']);
        $this->emp(['is_active' => false, 'resigned_on' => '2026-11-09']);

        $data = $this->data();
        $this->assertSame(1, $data['kpis']['joined']);
        $this->assertSame(1, $data['kpis']['resigned']);
        foreach (['teams', 'rosterBranches'] as $key) {
            $this->assertArrayNotHasKey($key, $data);
        }
        $this->assertArrayNotHasKey('quota_total', $data['kpis']);
        $this->assertArrayNotHasKey('quota_active', $data['kpis']);
    }

    public function test_query_count_is_constant_between_3_and_30_employees(): void
    {
        $this->seedVariety(3);
        $small = $this->countQueries();
        $this->seedVariety(27);
        $large = $this->countQueries();

        $this->assertLessThanOrEqual(2, $large - $small, "3 NV: {$small} query, 30 NV: {$large} query");
    }

    private function seedVariety(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $e = $this->emp(['joined_at' => '2026-11-05']);
            $this->contract($e, ['ends_on' => '2026-11-25']);
            EmployeeProfile::create(['employee_id' => $e->id, 'date_of_birth' => '1990-11-20']);
            AttendanceLog::create(['employee_id' => $e->id, 'work_date' => '2026-11-'.str_pad((string) (($i % 17) + 1), 2, '0', STR_PAD_LEFT), 'late_minutes' => $i % 3, 'overtime_hours' => 1]);
            LeaveRequest::create(['code' => 'Q'.$e->id, 'employee_id' => $e->id, 'date_from' => '2026-11-10', 'date_to' => '2026-11-12', 'type' => 'annual', 'reason' => 'x', 'status' => 'approved']);
        }
    }

    /** Đo riêng service: layout chung (sidebar redzone) có N+1 sẵn có, không thuộc phạm vi module này. */
    private function countQueries(): int
    {
        $this->actingAs($this->admin);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $data = app(HrDashboardService::class)->build($this->admin, '2026-11');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertGreaterThan(0, $data['kpis']['active']);

        return $queries;
    }

    public function test_reports_row_is_not_shown_and_payroll_remains_permission_gated(): void
    {
        $this->seed(PayrollPermissionsSeeder::class);

        $this->page()->assertOk()->assertDontSee('id="hrd-reports"', false)->assertDontSee('Báo cáo chi tiết');
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('view-hr-dashboard');
        $this->grantHrAccess($viewer);
        $this->page([], $viewer)->assertOk()->assertDontSee('id="hrd-reports"', false)->assertDontSee('Quỹ lương');
    }

    public function test_calendar_stats_expose_logs_and_on_time_counts(): void
    {
        $a = $this->emp();
        AttendanceLog::create(['employee_id' => $a->id, 'work_date' => '2026-11-10', 'late_minutes' => 10, 'overtime_hours' => 0]);
        AttendanceLog::create(['employee_id' => $a->id, 'work_date' => '2026-11-11', 'late_minutes' => 0, 'overtime_hours' => 0]);

        $stats = $this->data()['calendar']['stats'];
        $this->assertSame(2, $stats['logs']);
        $this->assertSame(1, $stats['on_time']);
    }

    public function test_payroll_months_expose_gross_net_and_deductions(): void
    {
        $this->seed(PayrollPermissionsSeeder::class);
        $period = $this->payrollPeriod($this->branch, '2026-10', 'locked', 1000000);
        $period->update(['totals' => array_merge($period->totals, ['gross' => 900, 'net' => 700, 'insurance_employee' => 100, 'pit' => 60, 'deductions_after_tax' => 40])]);

        $m = $this->data()['payroll']['months'][0];
        $this->assertSame(900, $m['gross']);
        $this->assertSame(700, $m['net']);
        $this->assertSame(200, $m['deductions']);
    }
}
