<?php

namespace Tests\Feature\Insurance;

use App\Models\InsuranceC12Record;
use App\Models\InsuranceChangeReport;
use App\Models\InsuranceMonthlyLine;
use App\Models\InsuranceUnitSetting;
use App\Models\PayrollLine;
use App\Models\PayrollParameter;
use App\Models\PayrollStaffingLine;
use App\Models\PayrollStaffingSheet;
use App\Services\Hr\Inbox\HrInboxService;
use App\Services\Hr\Inbox\Providers\InsuranceDebtProvider;
use App\Services\Hr\Inbox\Providers\PartTimeInsuranceRequiredProvider;
use App\Services\Hr\Insurance\InsuranceChangeDetector;
use App\Services\Hr\Insurance\InsuranceListService;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/** Hồi quy cho các lỗi Reviewer báo ở M7. */
class InsuranceReviewFixesTest extends InsuranceTestCase
{
    private function detect($period): void
    {
        app(InsuranceChangeDetector::class)->detect($period);
    }

    // ---- LỚN: kinh phí công đoàn của người bị bỏ qua vì nghỉ không lương -------------------

    public function test_union_fund_total_includes_unpaid_leave_lines_and_equals_payroll_total(): void
    {
        $period = $this->lockedPeriod(3);
        $first = PayrollLine::where('period_id', $period->id)->orderBy('id')->firstOrFail();
        $first->update(['insurance_skip_reason' => 'unpaid_leave', 'insurance_breakdown' => null, 'insurance_employee' => 0, 'insurance_employer' => 0, 'union_fund' => 200000]);
        app(InsuranceListService::class)->materialize($period);

        $totals = app(InsuranceListService::class)->fundTotals(InsuranceMonthlyLine::query()->where('period_id', $period->id));

        $payrollUnion = (int) PayrollLine::where('period_id', $period->id)->sum('union_fund');
        $this->assertGreaterThan(0, $payrollUnion);
        $this->assertSame($payrollUnion, $totals['funds']['union']['total']);
        $this->assertSame($payrollUnion, $totals['union']);
        $this->assertSame(2, $totals['headcount'], 'Người nghỉ không lương không tính vào số lao động đóng');
        $this->assertSame($totals['employee'] + $totals['employer'], $totals['total'], 'Tổng nộp BHXH vẫn không gồm công đoàn');
        $this->actingAs($this->hr)->get(route('insurance.index', ['tab' => 'funds', 'month' => '2026-11']))->assertOk()
            ->assertSee(number_format($payrollUnion, 0, ',', '.'));
    }

    // ---- NHỎ 1: chạy đua xoá biến động vừa đánh dấu đã báo --------------------------------

    public function test_unreported_changes_are_deleted_only_with_a_guard_on_reported_at(): void
    {
        [$a, $b] = [$this->employeeIn($this->branchA), $this->employeeIn($this->branchA)];
        $this->manualPeriod($this->branchA, '2026-10', [$a->id => [true, 5000000], $b->id => [true, 5000000]]);
        $period = $this->manualPeriod($this->branchA, '2026-11', [$a->id => [true, 6000000], $b->id => [true, 5000000]]);
        $this->detect($period);
        $this->assertSame(1, InsuranceChangeReport::count());
        InsuranceMonthlyLine::where('period_id', $period->id)->where('employee_id', $a->id)->update(['insured_salary' => 5000000]); // biến động không còn

        DB::enableQueryLog();
        $this->detect($period);
        $log = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $this->assertSame(0, InsuranceChangeReport::count());
        $delete = $log->first(fn ($q) => str_starts_with($q, 'delete from "insurance_change_reports"'));
        $this->assertNotNull($delete);
        $this->assertStringContainsString('"reported_at" is null', $delete);
        $this->assertTrue($log->contains(fn ($q) => str_contains($q, 'insurance_change_reports') && str_starts_with($q, 'select')), 'Có nạp bản ghi hiện có');
    }

    // ---- NHỎ 2: tháng trước bị mở lại ----------------------------------------------------

    public function test_lines_lose_stale_change_markers_when_the_previous_month_disappears(): void
    {
        $a = $this->employeeIn($this->branchA);
        $prev = $this->manualPeriod($this->branchA, '2026-10', [$a->id => [true, 5000000]]);
        $period = $this->manualPeriod($this->branchA, '2026-11', [$a->id => [true, 6000000]]);
        $this->detect($period);
        $line = InsuranceMonthlyLine::where('period_id', $period->id)->firstOrFail();
        $this->assertSame('adjust', $line->change_type);
        $this->assertSame(5000000, (int) $line->previous_insured_salary);

        InsuranceMonthlyLine::where('period_id', $prev->id)->delete(); // tháng trước mở lại
        $this->detect($period);

        $line->refresh();
        $this->assertSame('none', $line->change_type);
        $this->assertNull($line->previous_insured_salary);
    }

    // ---- NHỎ 3: forget() khoá kỳ ---------------------------------------------------------

    public function test_forget_does_nothing_when_the_period_was_locked_again(): void
    {
        $a = $this->employeeIn($this->branchA);
        $period = $this->manualPeriod($this->branchA, '2026-11', [$a->id => [true, 5000000]]); // trạng thái approved (đã chốt)

        app(InsuranceListService::class)->forget($period);
        $this->assertSame(1, InsuranceMonthlyLine::count(), 'Kỳ đã chốt lại thì không được xoá danh sách mới dựng');

        $period->update(['status' => 'open']);
        app(InsuranceListService::class)->forget($period);
        $this->assertSame(0, InsuranceMonthlyLine::count());
    }

    // ---- NHỎ 4: biến động đã báo nhưng số liệu đổi sau tính lại ---------------------------

    // ---- NHỎ 5: khoá duy nhất theo chi nhánh -----------------------------------------------

    public function test_same_employee_can_have_the_same_change_in_two_branches(): void
    {
        $e = $this->employeeIn($this->branchA);
        foreach ([$this->branchA, $this->branchB] as $branch) {
            $this->manualPeriod($branch, '2026-10', [$e->id => [false, 0]]);
            $this->detect($this->manualPeriod($branch, '2026-11', [$e->id => [true, 5000000]]));
        }

        $this->assertSame(2, InsuranceChangeReport::where('employee_id', $e->id)->where('change_type', 'new')->count());
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        InsuranceChangeReport::create(['branch_id' => $this->branchA->id, 'employee_id' => $e->id, 'period_start' => '2026-11-01', 'change_type' => 'new']);
    }

    // ---- NHỎ 6: modal "đã báo" mở lại với action đúng sau lỗi validate --------------------

    public function test_report_modal_reopens_with_the_right_action_after_a_validation_error(): void
    {
        $e = $this->employeeIn($this->branchA);
        $change = InsuranceChangeReport::create(['branch_id' => $this->branchA->id, 'employee_id' => $e->id, 'period_start' => '2026-11-01', 'change_type' => 'new']);
        $url = route('insurance.index', ['tab' => 'changes', 'month' => '2026-11']);

        $this->actingAs($this->hr)->from($url)->post(route('insurance.changes.report', $change), ['reference_no' => str_repeat('x', 101), '_modal' => 'report-insurance-change', '_change_id' => $change->id])
            ->assertRedirect($url)->assertSessionHasErrors('reference_no');
        $this->assertNull($change->fresh()->reported_at);

        $html = $this->actingAs($this->hr)->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('id="report-insurance-change-form" method="POST" action="'.route('insurance.changes.report', $change).'"', $html);
        $this->assertStringContainsString('name="_change_id"', $html);
    }

    // ---- NHỎ 7: ngưỡng bán thời gian bằng 0 -----------------------------------------------

    public function test_part_time_threshold_of_zero_means_not_configured(): void
    {
        PayrollParameter::create(['key' => 'insurance.part_time_min_salary', 'branch_id' => null, 'value' => 0, 'effective_from' => '2025-01-01', 'legal_basis' => 'x']);
        $sheet = PayrollStaffingSheet::create(['branch_id' => $this->branchA->id, 'period_start' => '2026-12-01', 'status' => 'draft', 'source' => 'manual']);
        $e = $this->emp(['employment_type' => 'part_time']);
        PayrollStaffingLine::create(['sheet_id' => $sheet->id, 'employee_id' => $e->id, 'base_salary' => 100, 'insured_salary' => 100, 'is_insured' => false,
            'employment_type' => 'part_time', 'contract_type' => 'part_time']);
        $service = new HrInboxService;

        $tasks = collect(app(PartTimeInsuranceRequiredProvider::class)->collect($service->context($this->admin, [])))->values();

        $this->assertCount(0, $tasks);
    }

    // ---- NHỎ 8: nợ chỉ xét C12 mới nhất của mỗi chi nhánh ----------------------------------

    public function test_debt_only_considers_the_latest_c12_of_each_branch(): void
    {
        InsuranceC12Record::create(['branch_id' => $this->branchA->id, 'period_start' => '2026-08-01', 'headcount' => 1, 'prior_balance' => -5]);
        InsuranceC12Record::create(['branch_id' => $this->branchA->id, 'period_start' => '2026-09-01', 'headcount' => 1, 'prior_balance' => 0]);
        $service = new HrInboxService;
        $run = fn () => collect(app(InsuranceDebtProvider::class)->collect($service->context($this->admin, [])))->values();

        $this->assertCount(0, $run(), 'Nợ cũ đã được tháng sau xoá thì không báo');

        $latest = InsuranceC12Record::create(['branch_id' => $this->branchA->id, 'period_start' => '2026-10-01', 'headcount' => 1, 'late_interest' => 10]);
        InsuranceC12Record::create(['branch_id' => $this->branchB->id, 'period_start' => '2026-01-01', 'headcount' => 1, 'prior_balance' => -1]);
        $tasks = $run();

        $this->assertEqualsCanonicalizing(['insurance_debt:'.$latest->id, 'insurance_debt:'.InsuranceC12Record::where('branch_id', $this->branchB->id)->value('id')], $tasks->pluck('key')->all());
    }

    // ---- NHỎ 9: lưu thiết lập đơn vị đồng thời lần đầu ------------------------------------

    public function test_first_save_of_unit_settings_survives_a_concurrent_insert(): void
    {
        $raced = false;
        InsuranceUnitSetting::creating(function () use (&$raced) {
            if (! $raced) {
                $raced = true;
                DB::table('insurance_unit_settings')->insert(['branch_id' => $this->branchA->id, 'pay_in_lieu_mode' => 'none', 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        $this->actingAs($this->hr)->put(route('insurance.settings.update', $this->branchA), ['unit_code' => 'RACE', 'pay_in_lieu_mode' => 'none'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertTrue($raced);
        $this->assertSame(1, InsuranceUnitSetting::where('branch_id', $this->branchA->id)->count());
        $this->assertSame('RACE', InsuranceUnitSetting::where('branch_id', $this->branchA->id)->value('unit_code'));
    }

    // ---- NHỎ 10: nhật ký tách quyền theo log_name ------------------------------------------

    private function logPermission(): void
    {
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'view-activity-log', 'guard_name' => 'web']);
    }

    public function test_activity_log_visibility_is_split_between_payroll_and_insurance(): void
    {
        $this->logPermission();
        activity()->useLog('payroll')->withProperties(['branch_id' => $this->branchA->id])->log('log_payroll_a');
        activity()->useLog('insurance')->withProperties(['branch_id' => $this->branchA->id])->log('log_insurance_a');
        activity()->useLog('default')->log('log_plain');
        $insuranceOnly = $this->userWith(['view-activity-log', 'view-insurance']);
        $payrollOnly = $this->userWith(['view-activity-log', 'view-payroll']);
        $both = $this->userWith(['view-activity-log', 'view-insurance', 'view-payroll']);

        $this->actingAs($insuranceOnly)->get(route('activity.log'))->assertOk()->assertSee('log_insurance_a')->assertDontSee('log_payroll_a')->assertSee('log_plain');
        $this->actingAs($payrollOnly)->get(route('activity.log'))->assertOk()->assertSee('log_payroll_a')->assertDontSee('log_insurance_a');
        $this->actingAs($both)->get(route('activity.log'))->assertOk()->assertSee('log_payroll_a')->assertSee('log_insurance_a');
    }

    public function test_scoped_insurance_viewer_still_sees_only_own_branch_insurance_logs(): void
    {
        $this->logPermission();
        activity()->useLog('insurance')->withProperties(['branch_id' => $this->branchA->id])->log('log_insurance_a');
        activity()->useLog('insurance')->withProperties(['branch_id' => $this->branchB->id])->log('log_insurance_b');
        $scoped = $this->userWith(['view-activity-log', 'view-insurance'], false);
        $this->inBranch($scoped, $this->branchA);

        $this->actingAs($scoped)->get(route('activity.log'))->assertOk()->assertSee('log_insurance_a')->assertDontSee('log_insurance_b');
    }

    // ---- NHỎ 11: số query khi chốt không tăng theo số nhân viên ---------------------------

    public function test_detecting_changes_uses_a_fixed_number_of_queries(): void
    {
        $measure = function (int $n, string $month, string $prevMonth): int {
            $prev = $this->manualPeriod($this->branchA, $prevMonth, []);
            $period = $this->manualPeriod($this->branchA, $month, []);
            for ($i = 0; $i < $n; $i++) {
                $e = $this->employeeIn($this->branchA);
                $this->line($prev, $e->id, true, 5000000);
                $this->line($period, $e->id, true, 6000000 + $i);
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->detect($period);
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertSame($n, InsuranceMonthlyLine::where('period_id', $period->id)->where('change_type', 'adjust')->count());
            $this->assertSame(5000000, (int) InsuranceMonthlyLine::where('period_id', $period->id)->orderBy('id')->value('previous_insured_salary'));

            return $count;
        };

        $small = $measure(3, '2026-03', '2026-02');
        $large = $measure(30, '2026-06', '2026-05');

        $this->assertSame($small, $large, "3 NV: {$small} query, 30 NV: {$large} query");
    }
}
