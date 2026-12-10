<?php

namespace Tests\Feature\Insurance;

use App\Models\InsuranceChangeReport;
use App\Models\InsuranceMonthlyLine;
use App\Services\Hr\Insurance\C12ReconciliationService;
use App\Services\Hr\Insurance\InsuranceChangeDetector;
use Spatie\Activitylog\Models\Activity;

/** Vòng cuối cơ chế "cần báo bổ sung": đóng được, giữ số đã khai, khôi phục khi đúng trở lại, mốc so sánh chỉ từ kỳ đã chốt. */
class InsuranceFinalRoundTest extends InsuranceTestCase
{
    private function detect($period): void
    {
        app(InsuranceChangeDetector::class)->detect($period);
    }

    /** Biến động "báo tăng" của $a đã báo; sau đó $a có dòng đóng ở tháng trước nên biến động không còn đúng (invalid). @return array{0: object, 1: object, 2: object, 3: InsuranceChangeReport} */
    private function invalidScenario(): array
    {
        $a = $this->employeeIn($this->branchA);
        $b = $this->employeeIn($this->branchA);
        $prev = $this->manualPeriod($this->branchA, '2026-10', [$b->id => [true, 5000000]]);
        $period = $this->manualPeriod($this->branchA, '2026-11', [$a->id => [true, 5000000], $b->id => [true, 5000000]]);
        $this->detect($period);
        $report = InsuranceChangeReport::where('employee_id', $a->id)->firstOrFail();
        $report->update(['reported_at' => '2026-11-25 09:00:00', 'reported_by' => $this->hr->id, 'reference_no' => 'DECL-1']);
        $oldLine = $this->line($prev, $a->id, true, 5000000);
        $this->detect($period);

        return [$a, $prev, $period, $report->refresh(), $oldLine];
    }

    public function test_invalid_change_closes_after_hr_reports_and_stays_closed_on_every_redetect(): void
    {
        [, $prev, $period, $report] = $this->invalidScenario();
        $this->assertTrue($report->resubmit_required);
        $this->assertSame('invalid', $report->resubmit_reason);
        $previouslyAt = $report->previously_reported_at;

        $this->actingAs($this->hr)->post(route('insurance.changes.report', $report), ['reference_no' => 'DECL-2'])->assertSessionHasNoErrors();
        $report->refresh();
        $this->assertNotNull($report->reported_at);
        $this->assertFalse($report->resubmit_required);
        $this->assertSame('invalid_resolved', $report->resubmit_reason);

        for ($i = 0; $i < 3; $i++) {
            $this->detect($period);
            app(InsuranceChangeDetector::class)->redetectNextMonth($prev);
        }

        $report->refresh();
        $this->assertNotNull($report->reported_at, 'Vẫn là đã báo');
        $this->assertFalse($report->resubmit_required);
        $this->assertSame('invalid_resolved', $report->resubmit_reason);
        $this->assertTrue($report->previously_reported_at->equalTo($previouslyAt));
        $this->assertSame('DECL-1', $report->previous_reference_no);
        $this->assertSame(1, Activity::where('description', 'reopened_insurance_changes')->count(), 'Không ghi log thêm');
    }

    public function test_declared_salaries_are_kept_across_recalculations_and_shown(): void
    {
        $a = $this->employeeIn($this->branchA);
        $this->manualPeriod($this->branchA, '2026-10', [$a->id => [true, 10000000]]);
        $period = $this->manualPeriod($this->branchA, '2026-11', [$a->id => [true, 12000000]]);
        $this->detect($period);
        $report = InsuranceChangeReport::firstOrFail();
        $report->update(['reported_at' => now(), 'reported_by' => $this->hr->id, 'reference_no' => 'R-1']);

        InsuranceMonthlyLine::where('period_id', $period->id)->update(['insured_salary' => 13000000]);
        for ($i = 0; $i < 3; $i++) {
            $this->detect($period);
        }

        $report->refresh();
        $this->assertSame(10000000, (int) $report->previous_from_salary);
        $this->assertSame(12000000, (int) $report->previous_to_salary);
        $this->assertSame(13000000, (int) $report->to_salary);
        $html = $this->actingAs($this->hr)->get(route('insurance.index', ['tab' => 'changes', 'month' => '2026-11']))->assertOk()->getContent();
        $this->assertStringContainsString('Đã khai: 10.000.000 → 12.000.000', $html);

        // Số đổi tiếp khi đang chờ báo bổ sung: số đã khai vẫn là của lần báo.
        InsuranceMonthlyLine::where('period_id', $period->id)->update(['insured_salary' => 14000000]);
        $this->detect($period);
        $report->refresh();
        $this->assertSame(12000000, (int) $report->previous_to_salary);
        $this->assertSame(14000000, (int) $report->to_salary);
    }

    public function test_invalid_change_that_becomes_true_again_with_the_declared_numbers_is_restored_as_reported(): void
    {
        [$a, $prev, $period, $report, $oldLine] = $this->invalidScenario();
        $this->assertSame('invalid', $report->resubmit_reason);

        $oldLine->delete(); // tháng trước không còn đóng: "báo tăng" 5.000.000 đúng trở lại
        $this->detect($period);

        $report->refresh();
        $this->assertSame('2026-11-25 09:00:00', $report->reported_at->toDateTimeString());
        $this->assertSame($this->hr->id, (int) $report->reported_by);
        $this->assertSame('DECL-1', $report->reference_no);
        $this->assertFalse($report->resubmit_required);
        $this->assertNull($report->resubmit_reason);
        $this->assertSame(5000000, (int) $report->to_salary);
        $this->detect($period); // ổn định
        $this->assertNotNull($report->fresh()->reported_at);
    }

    public function test_invalid_change_that_becomes_true_again_with_other_numbers_needs_resubmission_for_changed_numbers(): void
    {
        [$a, $prev, $period, $report, $oldLine] = $this->invalidScenario();

        $oldLine->delete();
        InsuranceMonthlyLine::where('period_id', $period->id)->where('employee_id', $a->id)->update(['insured_salary' => 6000000]);
        $this->detect($period);

        $report->refresh();
        $this->assertNull($report->reported_at);
        $this->assertTrue($report->resubmit_required);
        $this->assertSame('changed', $report->resubmit_reason);
        $this->assertSame(6000000, (int) $report->to_salary);
        $this->assertSame(5000000, (int) $report->previous_to_salary, 'Số đã khai giữ nguyên');
    }

    public function test_previous_month_leftover_lines_of_a_reopened_period_are_not_a_baseline(): void
    {
        $a = $this->employeeIn($this->branchA);
        $prev = $this->manualPeriod($this->branchA, '2026-10', [$a->id => [false, 0]]);
        $prev->update(['status' => 'open']); // đã mở lại nhưng dòng cũ còn sót
        $period = $this->manualPeriod($this->branchA, '2026-11', [$a->id => [true, 5000000]]);

        $this->detect($period);

        $this->assertSame(0, InsuranceChangeReport::count(), 'Không có mốc từ kỳ đã mở lại');
        $this->assertSame('none', InsuranceMonthlyLine::where('period_id', $period->id)->firstOrFail()->change_type);

        $prev->update(['status' => 'approved']); // chốt lại thì có mốc
        $this->detect($period);
        $this->assertSame(1, InsuranceChangeReport::where('change_type', 'new')->count());
    }

    public function test_c12_unreported_list_skips_new_changes_flagged_invalid(): void
    {
        $this->tolerance();
        $valid = $this->employeeIn($this->branchA);
        $invalid = $this->employeeIn($this->branchA);
        $changed = $this->employeeIn($this->branchA);
        $make = fn ($e, array $o = []) => InsuranceChangeReport::create($o + ['branch_id' => $this->branchA->id, 'employee_id' => $e->id, 'period_start' => '2026-11-01', 'change_type' => 'new']);
        $make($valid);
        $make($invalid, ['resubmit_required' => true, 'resubmit_reason' => 'invalid', 'previously_reported_at' => now()]);
        $make($changed, ['resubmit_required' => true, 'resubmit_reason' => 'changed', 'previously_reported_at' => now()]);
        $record = \App\Models\InsuranceC12Record::create(['branch_id' => $this->branchA->id, 'period_start' => '2026-11-01', 'headcount' => 0]);

        $ids = collect(app(C12ReconciliationService::class)->compare($record)['unreported'])->pluck('employee_id')->all();

        $this->assertEqualsCanonicalizing([$valid->id, $changed->id], $ids);
    }

    public function test_rollback_of_the_branch_unique_migration_refuses_when_duplicates_exist(): void
    {
        $e = $this->employeeIn($this->branchA);
        foreach ([$this->branchA, $this->branchB] as $branch) {
            InsuranceChangeReport::create(['branch_id' => $branch->id, 'employee_id' => $e->id, 'period_start' => '2026-11-01', 'change_type' => 'new']);
        }
        $migration = require base_path('database/migrations/2026_12_01_000030_scope_insurance_change_unique_by_branch.php');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('000030');
        $migration->down();
    }
}
