<?php

namespace Tests\Feature\Insurance;

use App\Models\InsuranceChangeReport;
use App\Models\InsuranceMonthlyLine;
use App\Models\PayrollLine;
use App\Services\Hr\Insurance\InsuranceChangeDetector;
use App\Services\Hr\Insurance\InsuranceListService;
use Illuminate\Support\Facades\Artisan;
use Spatie\Activitylog\Models\Activity;

/** Dựng danh sách đóng BHXH từ bảng lương đã chốt, phát hiện biến động, đánh dấu đã báo. */
class InsuranceMaterializeTest extends InsuranceTestCase
{
    public function test_locking_a_period_creates_lines_that_match_every_fund_of_the_breakdown(): void
    {
        $period = $this->calculatedPeriod(2);
        $this->assertSame(0, InsuranceMonthlyLine::count(), 'Tính lương chưa chốt thì chưa có danh sách BHXH');

        $this->periods()->lock($period, $this->admin);

        $this->assertSame(2, InsuranceMonthlyLine::where('period_id', $period->id)->count());
        foreach (PayrollLine::where('period_id', $period->id)->get() as $payroll) {
            $b = $payroll->insurance_breakdown;
            $this->assertNotEmpty($b['employee']);
            $line = InsuranceMonthlyLine::where('payroll_line_id', $payroll->id)->firstOrFail();
            $this->assertTrue($line->is_insured);
            $this->assertNull($line->skip_reason);
            $this->assertSame((int) $b['social_base'], (int) $line->base_social);
            $this->assertSame((int) $b['unemployment_base'], (int) $line->base_unemployment);
            $this->assertSame((int) $b['employee']['retirement'], (int) $line->emp_retirement);
            $this->assertSame((int) $b['employee']['health'], (int) $line->emp_health);
            $this->assertSame((int) $b['employee']['unemployment'], (int) $line->emp_unemployment);
            $this->assertSame((int) $b['employer']['sickness_maternity'], (int) $line->er_sickness);
            $this->assertSame((int) $b['employer']['retirement'], (int) $line->er_retirement);
            $this->assertSame((int) $b['employer']['occupational'], (int) $line->er_occupational);
            $this->assertSame((int) $b['employer']['health'], (int) $line->er_health);
            $this->assertSame((int) $b['employer']['unemployment'], (int) $line->er_unemployment);
            // Khớp tổng đã có trên dòng lương (không tính lại).
            $this->assertSame($payroll->money('insurance_employee'), (int) $line->employee_total);
            $this->assertSame($payroll->money('insurance_employer'), (int) $line->employer_total);
            $this->assertSame($payroll->money('union_fund'), (int) $line->er_union_fund);
            $this->assertSame((int) $line->employee_total + (int) $line->employer_total, (int) $line->total);
            $this->assertSame($payroll->money('insured_salary'), (int) $line->insured_salary);
        }
    }

    public function test_fund_totals_equal_the_sum_of_lines_and_split_employee_employer(): void
    {
        $period = $this->lockedPeriod(3);
        $totals = app(InsuranceListService::class)->fundTotals(InsuranceMonthlyLine::query()->where('period_id', $period->id));
        $lines = InsuranceMonthlyLine::where('period_id', $period->id)->get();

        $this->assertSame(3, $totals['headcount']);
        $this->assertSame((int) $lines->sum('insured_salary'), $totals['insured_salary_fund']);
        $this->assertSame((int) $lines->sum('emp_retirement'), $totals['funds']['retirement']['employee']);
        $this->assertSame((int) $lines->sum('er_retirement'), $totals['funds']['retirement']['employer']);
        $this->assertSame((int) $lines->sum('er_sickness'), $totals['funds']['sickness']['total']);
        $this->assertSame((int) $lines->sum('emp_health') + (int) $lines->sum('er_health'), $totals['funds']['health']['total']);
        $this->assertSame((int) $lines->sum('emp_unemployment') + (int) $lines->sum('er_unemployment'), $totals['funds']['unemployment']['total']);
        $this->assertSame((int) $lines->sum('er_occupational'), $totals['funds']['occupational']['total']);
        $this->assertSame((int) $lines->sum('er_union_fund'), $totals['funds']['union']['total']);
        $this->assertSame((int) $lines->sum('employee_total'), $totals['employee']);
        $this->assertSame((int) $lines->sum('employer_total'), $totals['employer']);
        $this->assertSame((int) $lines->sum('total'), $totals['total']);
        $this->assertSame($totals['employee'] + $totals['employer'], $totals['total']);
        // Tổng khớp với tổng bảng lương.
        $this->assertSame($period->lines()->get()->sum(fn ($l) => $l->money('insurance_employee')), $totals['employee']);
        $this->assertSame($period->lines()->get()->sum(fn ($l) => $l->money('insurance_employer')), $totals['employer']);
    }

    public function test_reopening_deletes_lines_and_relocking_does_not_duplicate(): void
    {
        $period = $this->lockedPeriod(2);
        $this->assertSame(2, InsuranceMonthlyLine::count());

        $this->periods()->reopen($period, $this->admin, 'Sai số');
        $this->assertSame(0, InsuranceMonthlyLine::count());

        $this->periods()->calculate($period->refresh(), $this->admin);
        $this->periods()->lock($period->refresh(), $this->admin);
        $this->assertSame(2, InsuranceMonthlyLine::count());

        // Phát lại sự kiện chốt (hoặc chạy lại dựng danh sách) cũng không nhân đôi.
        app(InsuranceListService::class)->materialize($period->refresh());
        app(InsuranceListService::class)->materialize($period->refresh());
        $this->assertSame(2, InsuranceMonthlyLine::count());
    }

    public function test_reopen_keeps_reported_changes_and_drops_unreported_ones(): void
    {
        $a = $this->employeeIn($this->branchA);
        $b = $this->employeeIn($this->branchA);
        $this->manualPeriod($this->branchA, '2026-10', [$a->id => [true, 5000000]]);
        $period = $this->manualPeriod($this->branchA, '2026-11', [$a->id => [true, 5000000], $b->id => [true, 6000000]]);
        app(InsuranceChangeDetector::class)->detect($period);
        $reported = InsuranceChangeReport::firstOrFail();
        $reported->update(['reported_at' => now()]);
        $c = $this->employeeIn($this->branchA);
        InsuranceChangeReport::create(['branch_id' => $this->branchA->id, 'employee_id' => $c->id, 'period_start' => '2026-11-01', 'change_type' => 'new']);

        $period->update(['status' => 'open']); // forget chỉ xoá khi kỳ thật sự đã mở lại
        app(InsuranceListService::class)->forget($period);

        $this->assertSame(0, InsuranceMonthlyLine::where('period_id', $period->id)->count());
        $this->assertSame([$reported->id], InsuranceChangeReport::pluck('id')->all());
    }

    public function test_artisan_command_rebuilds_lines_for_periods_locked_before_m7_without_duplicates(): void
    {
        $period = $this->lockedPeriod(2);
        InsuranceMonthlyLine::query()->delete(); // kỳ chốt trước khi có M7
        $this->assertSame(0, InsuranceMonthlyLine::count());

        Artisan::call('insurance:materialize');
        $this->assertSame(2, InsuranceMonthlyLine::count());
        Artisan::call('insurance:materialize', ['period' => $period->id]);
        Artisan::call('insurance:materialize');
        $this->assertSame(2, InsuranceMonthlyLine::count());
    }

    public function test_open_period_is_not_materialized(): void
    {
        $period = $this->calculatedPeriod(1);
        $this->assertSame(0, app(InsuranceListService::class)->materialize($period));
        $this->assertSame(0, InsuranceMonthlyLine::count());
    }

    public function test_exempt_contract_has_a_skip_reason_and_does_not_count(): void
    {
        $this->seedParams();
        $this->setting($this->branchA);
        $insured = $this->goodEmployee(['branch_id' => $this->branchA->id]);
        $exempt = $this->goodEmployee(['branch_id' => $this->branchA->id], ['type' => 'collaborator']);
        $this->work($insured, $this->thirteenDays());
        $this->work($exempt, $this->thirteenDays());
        $this->approvedSheet($this->branchA);
        $period = $this->makePeriod();
        $this->periods()->calculate($period, $this->admin);
        $this->periods()->lock($period->refresh(), $this->admin);

        $skipped = InsuranceMonthlyLine::where('employee_id', $exempt->id)->firstOrFail();
        $this->assertFalse($skipped->is_insured);
        $this->assertSame('not_insured', $skipped->skip_reason);
        $this->assertSame(0, (int) $skipped->total);
        $this->assertTrue(InsuranceMonthlyLine::where('employee_id', $insured->id)->firstOrFail()->is_insured);

        $totals = app(InsuranceListService::class)->fundTotals(InsuranceMonthlyLine::query()->where('period_id', $period->id));
        $this->assertSame(1, $totals['headcount']);

        $html = $this->actingAs($this->hr)->get(route('insurance.index', ['tab' => 'skipped', 'month' => '2026-11', 'branch' => $this->branchA->id]))->assertOk()->getContent();
        $this->assertStringContainsString($exempt->name, $html);
        $this->assertStringContainsString('Không thuộc diện đóng bảo hiểm', $html);
        $this->assertStringNotContainsString($insured->name, $html);
    }

    public function test_unpaid_leave_skip_keeps_the_union_fund_but_not_the_insurance_amounts(): void
    {
        $period = $this->lockedPeriod(1);
        PayrollLine::where('period_id', $period->id)->update(['is_insured' => true, 'insurance_skip_reason' => 'unpaid_leave', 'insurance_breakdown' => null,
            'insurance_employee' => 0, 'insurance_employer' => 0, 'union_fund' => 200000]);

        app(InsuranceListService::class)->materialize($period);

        $line = InsuranceMonthlyLine::firstOrFail();
        $this->assertFalse($line->is_insured);
        $this->assertSame('unpaid_leave', $line->skip_reason);
        $this->assertSame(200000, (int) $line->er_union_fund);
        $this->assertSame(0, (int) $line->total);
        $this->assertSame(0, (int) $line->insured_salary);
    }

    public function test_detector_finds_new_stop_and_adjust_against_the_previous_month(): void
    {
        [$same, $quit, $raised, $joined, $gone, $never] = collect(range(1, 6))->map(fn () => $this->employeeIn($this->branchA))->all();
        $this->manualPeriod($this->branchA, '2026-10', [$same->id => [true, 5000000], $quit->id => [true, 5000000], $raised->id => [true, 5000000],
            $joined->id => [false, 0], $gone->id => [true, 7000000], $never->id => [false, 0]]);
        $period = $this->manualPeriod($this->branchA, '2026-11', [$same->id => [true, 5000000], $quit->id => [false, 0], $raised->id => [true, 5500000],
            $joined->id => [true, 4000000], $never->id => [false, 0]]);

        app(InsuranceChangeDetector::class)->detect($period);

        $reports = InsuranceChangeReport::all()->keyBy(fn ($r) => $r->employee_id.'|'.$r->change_type);
        $this->assertCount(4, $reports);
        $this->assertSame(4000000, (int) $reports["{$joined->id}|new"]->to_salary);
        $this->assertNull($reports["{$joined->id}|new"]->from_salary);
        $this->assertSame(5000000, (int) $reports["{$quit->id}|stop"]->from_salary);
        $this->assertSame(7000000, (int) $reports["{$gone->id}|stop"]->from_salary);
        $this->assertSame(5000000, (int) $reports["{$raised->id}|adjust"]->from_salary);
        $this->assertSame(5500000, (int) $reports["{$raised->id}|adjust"]->to_salary);
        $this->assertTrue($reports->every(fn ($r) => $r->reported_at === null && (int) $r->branch_id === $this->branchA->id));
        $types = InsuranceMonthlyLine::where('period_id', $period->id)->pluck('change_type', 'employee_id');
        $this->assertSame('none', $types[$same->id]);
        $this->assertSame('stop', $types[$quit->id]);
        $this->assertSame('adjust', $types[$raised->id]);
        $this->assertSame('new', $types[$joined->id]);
        $this->assertSame('none', $types[$never->id]);

        app(InsuranceChangeDetector::class)->detect($period); // chạy lại không tạo trùng
        $this->assertSame(4, InsuranceChangeReport::count());
    }

    public function test_detector_does_nothing_without_a_previous_month_baseline(): void
    {
        $a = $this->employeeIn($this->branchA);
        $period = $this->manualPeriod($this->branchA, '2026-11', [$a->id => [true, 5000000]]);

        app(InsuranceChangeDetector::class)->detect($period);

        $this->assertSame(0, InsuranceChangeReport::count());
    }

    public function test_locking_a_real_period_detects_new_hires_against_last_month(): void
    {
        $period = $this->calculatedPeriod(2);
        $ids = $period->lines()->orderBy('id')->pluck('employee_id');
        $salary = $period->lines()->orderBy('id')->firstOrFail()->money('insured_salary');
        $this->manualPeriod($this->branchA, '2026-10', [$ids[0] => [true, $salary]]);

        $this->periods()->lock($period, $this->admin);

        $report = InsuranceChangeReport::firstOrFail();
        $this->assertSame('new', $report->change_type);
        $this->assertSame((int) $ids[1], (int) $report->employee_id);
        $this->assertSame(1, InsuranceChangeReport::count());
    }

    public function test_marking_reported_is_idempotent_and_keeps_the_first_timestamp(): void
    {
        $e = $this->employeeIn($this->branchA);
        $change = InsuranceChangeReport::create(['branch_id' => $this->branchA->id, 'employee_id' => $e->id, 'period_start' => '2026-11-01', 'change_type' => 'new', 'to_salary' => 5000000]);

        $this->actingAs($this->hr)->post(route('insurance.changes.report', $change), ['reference_no' => 'REF-1', 'note' => 'Lần đầu'])->assertSessionHasNoErrors()->assertRedirect();
        $first = $change->fresh();
        $this->assertNotNull($first->reported_at);
        $this->assertSame($this->hr->id, (int) $first->reported_by);
        $this->assertSame('REF-1', $first->reference_no);

        $this->travel(2)->hours();
        $this->actingAs($this->admin)->post(route('insurance.changes.report', $change), ['reference_no' => 'REF-2'])->assertRedirect();

        $again = $change->fresh();
        $this->assertTrue($again->reported_at->equalTo($first->reported_at));
        $this->assertSame('REF-1', $again->reference_no);
        $this->assertSame($this->hr->id, (int) $again->reported_by);
        $logs = Activity::where('log_name', 'insurance')->where('description', 'reported_insurance_change')->get();
        $this->assertCount(1, $logs);
        $this->assertSame($this->branchA->id, (int) $logs[0]->properties['branch_id']);
        $this->assertDoesNotMatchRegularExpression('/\d{4,}/', $logs[0]->description);
    }

    public function test_redetect_refreshes_unreported_numbers_and_leaves_unchanged_reported_ones_alone(): void
    {
        [$a, $b] = [$this->employeeIn($this->branchA), $this->employeeIn($this->branchA)];
        $this->manualPeriod($this->branchA, '2026-10', [$a->id => [true, 5000000], $b->id => [true, 5000000]]);
        $period = $this->manualPeriod($this->branchA, '2026-11', [$a->id => [true, 6000000], $b->id => [true, 7000000]]);
        app(InsuranceChangeDetector::class)->detect($period);
        $reported = InsuranceChangeReport::where('employee_id', $a->id)->firstOrFail();
        $reported->update(['reported_at' => now(), 'reference_no' => 'KEEP']);

        InsuranceMonthlyLine::where('period_id', $period->id)->where('employee_id', $b->id)->update(['insured_salary' => 7500000]);
        app(InsuranceChangeDetector::class)->detect($period);

        $this->assertNotNull($reported->fresh()->reported_at, 'Số liệu không đổi thì vẫn là đã báo');
        $this->assertSame('KEEP', $reported->fresh()->reference_no);
        $this->assertSame(7500000, (int) InsuranceChangeReport::where('employee_id', $b->id)->firstOrFail()->to_salary);
    }
}
