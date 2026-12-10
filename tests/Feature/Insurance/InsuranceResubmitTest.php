<?php

namespace Tests\Feature\Insurance;

use App\Models\InsuranceC12Record;
use App\Models\InsuranceChangeReport;
use App\Models\InsuranceMonthlyLine;
use App\Models\User;
use App\Services\Hr\Insurance\C12ReconciliationService;
use App\Services\Hr\Insurance\InsuranceChangeDetector;
use App\Services\Hr\Insurance\InsuranceListService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/** Lịch sử đã báo cơ quan BHXH không bao giờ mất: báo bổ sung, không xoá tự động, idempotent; và các sửa nhỏ đi kèm. */
class InsuranceResubmitTest extends InsuranceTestCase
{
    private function detect($period): void
    {
        app(InsuranceChangeDetector::class)->detect($period);
    }

    public function test_reported_change_moves_to_resubmit_and_survives_every_later_recalculation(): void
    {
        $a = $this->employeeIn($this->branchA);
        $this->manualPeriod($this->branchA, '2026-10', [$a->id => [true, 10000000]]);
        $period = $this->manualPeriod($this->branchA, '2026-11', [$a->id => [true, 12000000]]);
        $this->detect($period);
        $report = InsuranceChangeReport::firstOrFail();
        $reportedAt = now()->startOfSecond();
        $report->update(['reported_at' => $reportedAt, 'reported_by' => $this->hr->id, 'reference_no' => 'R-1', 'note' => 'Ghi chú cũ']);

        $this->detect($period); // số liệu không đổi: vẫn đã báo
        $this->assertNotNull($report->fresh()->reported_at);
        $this->assertFalse($report->fresh()->resubmit_required);

        InsuranceMonthlyLine::where('period_id', $period->id)->update(['insured_salary' => 13000000]);
        $this->detect($period);

        $report->refresh();
        $this->assertNull($report->reported_at);
        $this->assertNull($report->reported_by);
        $this->assertTrue($report->resubmit_required);
        $this->assertSame('changed', $report->resubmit_reason);
        $this->assertTrue($report->previously_reported_at->equalTo($reportedAt));
        $this->assertSame($this->hr->id, (int) $report->previously_reported_by);
        $this->assertSame('R-1', $report->previous_reference_no);
        $this->assertSame(13000000, (int) $report->to_salary);
        $this->assertSame('Ghi chú cũ', $report->note, 'Ghi chú không bị đụng tới');
        $log = Activity::where('log_name', 'insurance')->where('description', 'reopened_insurance_changes')->firstOrFail();
        $this->assertSame($this->branchA->id, (int) $log->properties['branch_id']);
        $this->assertSame('R-1', $log->properties['items'][0]['reference_no']);
        $this->assertSame($this->hr->id, (int) $log->properties['items'][0]['reported_by']);
        $this->assertNotNull($log->properties['items'][0]['reported_at']);

        // Tính lại, quên và chốt lại nhiều lần: bản ghi còn nguyên, lịch sử giữ, không phình.
        $snapshot = fn () => InsuranceChangeReport::firstOrFail()->only(['previously_reported_at', 'previously_reported_by', 'previous_reference_no', 'note', 'resubmit_required', 'to_salary']);
        $expected = $snapshot();
        for ($i = 0; $i < 3; $i++) {
            $this->detect($period);
        }
        $period->update(['status' => 'open']);
        app(InsuranceListService::class)->forget($period);
        app(InsuranceListService::class)->forget($period);
        $this->assertSame(1, InsuranceChangeReport::count(), 'forget không xoá bản ghi đang cần báo bổ sung');
        $period->update(['status' => 'approved']);
        $this->line($period, $a->id, true, 13000000);
        $this->detect($period);
        $this->detect($period);
        $this->assertSame(1, InsuranceChangeReport::count());
        $this->assertEquals($expected, $snapshot());
        $this->assertSame(1, Activity::where('description', 'reopened_insurance_changes')->count(), 'Không mở lại lặp mỗi lần tính lại');

        // Báo lại: nối ghi chú, giữ số tham chiếu khi form trống, đóng cờ cần báo bổ sung.
        $this->actingAs($this->hr)->post(route('insurance.changes.report', $report), ['note' => 'Đã báo bổ sung'])->assertSessionHasNoErrors();
        $report->refresh();
        $this->assertNotNull($report->reported_at);
        $this->assertFalse($report->resubmit_required);
        $this->assertNull($report->resubmit_reason);
        $this->assertSame('R-1', $report->reference_no);
        $this->assertSame('Ghi chú cũ | Đã báo bổ sung', $report->note);
        $this->assertNotNull($report->previously_reported_at, 'Lịch sử lần báo trước vẫn còn');
        $this->detect($period); // đã đóng: các lần tính lại sau không mở lại
        $this->assertNotNull($report->fresh()->reported_at);
        $this->assertSame('Ghi chú cũ | Đã báo bổ sung', $report->fresh()->note);
    }

    public function test_reporting_again_with_a_new_reference_keeps_the_old_one_as_previous(): void
    {
        $a = $this->employeeIn($this->branchA);
        $report = InsuranceChangeReport::create(['branch_id' => $this->branchA->id, 'employee_id' => $a->id, 'period_start' => '2026-11-01', 'change_type' => 'adjust',
            'resubmit_required' => true, 'resubmit_reason' => 'changed', 'previously_reported_at' => now()->subDay(), 'previous_reference_no' => 'OLD', 'reference_no' => 'OLD']);

        $this->actingAs($this->hr)->post(route('insurance.changes.report', $report), ['reference_no' => 'NEW'])->assertSessionHasNoErrors();

        $report->refresh();
        $this->assertSame('NEW', $report->reference_no);
        $this->assertSame('OLD', $report->previous_reference_no);
        $this->assertNull($report->note);
        $this->assertFalse($report->resubmit_required);
    }

    public function test_reported_change_that_is_no_longer_true_is_flagged_not_deleted_and_only_with_a_baseline(): void
    {
        $a = $this->employeeIn($this->branchA);
        $b = $this->employeeIn($this->branchA);
        $prev = $this->manualPeriod($this->branchA, '2026-10', [$b->id => [true, 5000000]]);
        $period = $this->manualPeriod($this->branchA, '2026-11', [$a->id => [true, 5000000], $b->id => [true, 5000000]]);
        $this->detect($period);
        $report = InsuranceChangeReport::where('employee_id', $a->id)->firstOrFail();
        $report->update(['reported_at' => now()]);

        // Không có mốc so sánh (tháng trước mở lại): không đụng tới biến động đã báo.
        InsuranceMonthlyLine::where('period_id', $prev->id)->delete();
        $this->detect($period);
        $this->assertNotNull($report->fresh()->reported_at);

        // Có mốc, nhưng nhân viên đã đóng từ tháng trước nên "báo tăng" không còn đúng: đánh dấu cần báo bổ sung, KHÔNG xoá.
        $this->line($prev, $a->id, true, 5000000);
        $this->line($prev, $b->id, true, 5000000);
        $this->detect($period);
        $this->detect($period);
        $report->refresh();
        $this->assertNull($report->reported_at);
        $this->assertTrue($report->resubmit_required);
        $this->assertSame('invalid', $report->resubmit_reason);
        $this->assertNotNull($report->previously_reported_at);
        $this->assertSame(1, Activity::where('description', 'reopened_insurance_changes')->count());
    }

    public function test_changes_tab_shows_resubmit_badge_previous_report_and_note(): void
    {
        $a = $this->employeeIn($this->branchA);
        InsuranceChangeReport::create(['branch_id' => $this->branchA->id, 'employee_id' => $a->id, 'period_start' => '2026-11-01', 'change_type' => 'adjust', 'resubmit_required' => true,
            'resubmit_reason' => 'changed', 'previously_reported_at' => '2026-11-20 08:00:00', 'previous_reference_no' => 'OLD-9', 'note' => 'Ghi chú hiển thị']);

        $html = $this->actingAs($this->hr)->get(route('insurance.index', ['tab' => 'changes', 'month' => '2026-11']))->assertOk()->getContent();

        $this->assertStringContainsString('Cần báo bổ sung', $html);
        $this->assertStringContainsString('Đã từng báo ngày 20/11/2026', $html);
        $this->assertStringContainsString('OLD-9', $html);
        $this->assertStringContainsString('Ghi chú hiển thị', $html);
        $this->assertStringContainsString('Số liệu đổi sau khi tính lại', $html);
    }

    public function test_activity_log_branch_scope_follows_the_payroll_access_rules(): void
    {
        Permission::firstOrCreate(['name' => 'view-activity-log', 'guard_name' => 'web']);
        activity()->useLog('insurance')->withProperties(['branch_id' => $this->branchA->id])->log('log_insurance_a');
        activity()->useLog('insurance')->withProperties(['branch_id' => $this->branchB->id])->log('log_insurance_b');
        // Có nhân viên ở chi nhánh A nhưng KHÔNG có view-hr-team và không có phạm vi toàn hệ thống: PayrollAccess trả mảng rỗng.
        $noScope = User::factory()->create();
        $noScope->givePermissionTo(['view-activity-log', 'view-insurance']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->inBranch($noScope, $this->branchA);

        $this->actingAs($noScope)->get(route('activity.log'))->assertOk()->assertDontSee('log_insurance_a')->assertDontSee('log_insurance_b');
        $all = $this->userWith(['view-activity-log', 'view-insurance']);
        $this->actingAs($all)->get(route('activity.log'))->assertOk()->assertSee('log_insurance_a')->assertSee('log_insurance_b');
    }

    public function test_lines_left_behind_by_a_failed_reopen_listener_are_hidden_and_cleaned_by_the_command(): void
    {
        $period = $this->lockedPeriod(2);
        $this->tolerance();
        $period->update(['status' => 'open']); // kỳ mở lại nhưng listener forget bị lỗi nên dòng cũ còn đó
        $this->assertSame(2, InsuranceMonthlyLine::count());

        $html = $this->actingAs($this->hr)->get(route('insurance.index', ['month' => '2026-11', 'branch' => $this->branchA->id]))->assertOk()->getContent();
        $this->assertStringContainsString('Chưa có danh sách đóng BHXH', $html);
        $record = InsuranceC12Record::create(['branch_id' => $this->branchA->id, 'period_start' => '2026-11-01', 'headcount' => 2]);
        $this->assertSame('unchecked', app(C12ReconciliationService::class)->compare($record)['status']);

        Artisan::call('insurance:materialize');
        $this->assertSame(0, InsuranceMonthlyLine::count());
    }

    public function test_sync_uses_a_fixed_number_of_queries_when_many_changes_move_at_once(): void
    {
        $measure = function (int $n, string $month, string $prevMonth): int {
            $prev = $this->manualPeriod($this->branchA, $prevMonth, []);
            $period = $this->manualPeriod($this->branchA, $month, []);
            for ($i = 0; $i < $n; $i++) {
                $e = $this->employeeIn($this->branchA);
                $this->line($prev, $e->id, true, 5000000);
                $this->line($period, $e->id, true, 6000000);
            }
            $this->detect($period);
            // Một nửa đã báo, nửa kia chưa; rồi số liệu của TẤT CẢ đổi: nửa đã báo chuyển sang cần báo bổ sung, nửa chưa báo cập nhật số.
            $reports = InsuranceChangeReport::where('period_start', $month.'-01')->orderBy('id')->get();
            InsuranceChangeReport::whereIn('id', $reports->take(intdiv($n, 2))->pluck('id'))->update(['reported_at' => now(), 'reported_by' => $this->hr->id]);
            InsuranceMonthlyLine::where('period_id', $period->id)->update(['insured_salary' => 7000000]);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->detect($period);
            $changing = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertSame(intdiv($n, 2), InsuranceChangeReport::where('period_start', $month.'-01')->where('resubmit_required', true)->count());
            $this->assertSame($n, InsuranceChangeReport::where('period_start', $month.'-01')->where('to_salary', 7000000)->count());

            // Xoá hàng loạt: số liệu quay về như tháng trước thì biến động chưa từng báo biến mất, bản đã từng báo ở lại.
            InsuranceMonthlyLine::where('period_id', $period->id)->update(['insured_salary' => 5000000]);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->detect($period);
            $deleting = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertSame(intdiv($n, 2), InsuranceChangeReport::where('period_start', $month.'-01')->count());

            return $changing * 1000 + $deleting;
        };

        $small = $measure(4, '2026-03', '2026-02');
        $large = $measure(40, '2026-06', '2026-05');

        $this->assertSame($small, $large, 'Số query phải cố định (đổi số và chuyển bổ sung ; xoá)');
    }
}
