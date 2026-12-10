<?php

namespace Tests\Unit\HrInbox;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\InsuranceC12Record;
use App\Models\InsuranceChangeReport;
use App\Models\InsuranceUnitSetting;
use App\Models\PayrollParameter;
use App\Models\PayrollStaffingLine;
use App\Models\PayrollStaffingSheet;
use App\Models\Team;
use App\Models\User;
use App\Services\Hr\Inbox\HrInboxService;
use App\Services\Hr\Inbox\Providers\InsuranceC12MismatchProvider;
use App\Services\Hr\Inbox\Providers\InsuranceChangeUnreportedProvider;
use App\Services\Hr\Inbox\Providers\InsuranceDebtProvider;
use App\Services\Hr\Inbox\Providers\PartTimeInsuranceRequiredProvider;
use Database\Seeders\InsurancePermissionsSeeder;

/** 4 provider việc cần xử lý của BHXH (M7). Hôm nay = 2026-11-18. Mô tả không chứa số tiền. */
class InsuranceProvidersTest extends InboxTestCase
{
    private const BIG = 987654321;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InsurancePermissionsSeeder::class);
    }

    private function c12(string $month = '2026-10', array $o = [], ?Branch $branch = null): InsuranceC12Record
    {
        return InsuranceC12Record::create($o + ['branch_id' => ($branch ?? $this->branch)->id, 'period_start' => $month.'-01', 'headcount' => 3,
            'insured_salary_fund' => self::BIG, 'amount_due' => self::BIG, 'prior_balance' => 0, 'late_interest' => 0, 'match_status' => 'matched']);
    }

    private function mismatch(int $diff = 2): array
    {
        return [['field' => 'headcount', 'label' => 'Số lao động tham gia', 'c12' => 5, 'system' => 3, 'diff' => $diff],
            ['field' => 'amount_due', 'label' => 'Số tiền phải đóng', 'c12' => self::BIG, 'system' => 1, 'diff' => self::BIG - 1]];
    }

    /** Người chỉ thấy một chi nhánh (view-insurance + view-hr-team). */
    private function scoped(Branch $branch, array $permissions = ['view-insurance']): User
    {
        $u = User::factory()->create();
        $u->givePermissionTo(array_merge($permissions, ['view-hr-team']));
        $team = Team::firstOrCreate(['branch_id' => $branch->id, 'code' => 'TS'.$branch->id], ['name' => 'Team S'.$branch->id, 'is_active' => true, 'is_office' => true]);
        $this->emp(['user_id' => $u->id, 'branch_id' => $branch->id, 'team_id' => $team->id]);

        return $u;
    }

    private function assertNoMoney(\App\Services\Hr\Inbox\HrTask $task): void
    {
        foreach ([$task->title, $task->description, $task->basis] as $text) {
            $this->assertStringNotContainsString((string) self::BIG, $text);
            $this->assertStringNotContainsString('987.654.321', $text);
            $this->assertStringNotContainsString('987,654,321', $text);
        }
    }

    // ---- InsuranceC12MismatchProvider --------------------------------

    public function test_mismatched_c12_is_reported_with_the_mismatched_items_and_no_money(): void
    {
        $record = $this->c12('2026-10', ['match_status' => 'mismatched', 'mismatches' => $this->mismatch()]);

        $tasks = $this->run_(InsuranceC12MismatchProvider::class);

        $this->assertCount(1, $tasks);
        $task = $tasks[0];
        $this->assertMatchesRegularExpression('/^insurance_c12:'.$record->id.':[0-9a-f]{8}$/', $task->key);
        $this->assertSame('urgent', $task->severity);
        $this->assertStringContainsString('Số lao động tham gia', $task->description);
        $this->assertStringContainsString('Số tiền phải đóng', $task->description);
        $this->assertStringContainsString('10/2026', $task->title);
        $this->assertSame('view-insurance', $task->actionPermission);
        $this->assertStringContainsString('insurance/c12', (string) $task->actionUrl);
        $this->assertNoMoney($task);
        $this->assertNotNull((new HrInboxService)->find($this->admin, $task->key));
        $this->assertSame('insurance', app(InsuranceC12MismatchProvider::class)->category());
    }

    public function test_key_changes_when_the_mismatch_changes_so_a_dismissed_task_returns(): void
    {
        $record = $this->c12('2026-10', ['match_status' => 'mismatched', 'mismatches' => $this->mismatch(2)]);
        $first = $this->run_(InsuranceC12MismatchProvider::class)[0]->key;
        $record->update(['mismatches' => $this->mismatch(3)]);

        $this->assertNotSame($first, $this->run_(InsuranceC12MismatchProvider::class)[0]->key);
    }

    public function test_matched_or_unchecked_c12_is_not_reported(): void
    {
        $this->c12('2026-10', ['match_status' => 'matched']);
        $this->c12('2026-09', ['match_status' => 'unchecked']);

        $this->assertCount(0, $this->run_(InsuranceC12MismatchProvider::class));
    }

    public function test_c12_mismatch_respects_permission_and_branch_scope(): void
    {
        $other = Branch::create(['name' => 'Branch B', 'code' => 'BB', 'is_active' => true]);
        $this->c12('2026-10', ['match_status' => 'mismatched', 'mismatches' => $this->mismatch()]);
        $this->c12('2026-10', ['match_status' => 'mismatched', 'mismatches' => $this->mismatch()], $other);

        $this->assertCount(2, $this->run_(InsuranceC12MismatchProvider::class));
        $this->assertCount(1, $this->run_(InsuranceC12MismatchProvider::class, [], $this->scoped($this->branch)));
        $this->assertCount(0, $this->run_(InsuranceC12MismatchProvider::class, [], $this->scoped($this->branch, ['view-payouts'])));
    }

    // ---- InsuranceDebtProvider ---------------------------------------

    public function test_negative_prior_balance_is_reported_as_debt_without_money(): void
    {
        $record = $this->c12('2026-10', ['prior_balance' => -self::BIG]);

        $tasks = $this->run_(InsuranceDebtProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame('insurance_debt:'.$record->id, $tasks[0]->key);
        $this->assertSame('urgent', $tasks[0]->severity);
        $this->assertStringContainsString('số dư kỳ trước âm', $tasks[0]->description);
        $this->assertNoMoney($tasks[0]);
        $this->assertNotNull((new HrInboxService)->find($this->admin, $tasks[0]->key));
    }

    public function test_late_interest_is_reported_as_debt(): void
    {
        $this->c12('2026-10', ['late_interest' => self::BIG]);

        $tasks = $this->run_(InsuranceDebtProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertStringContainsString('chậm đóng', $tasks[0]->description);
        $this->assertNoMoney($tasks[0]);
    }

    public function test_c12_without_debt_is_not_reported_and_scope_is_enforced(): void
    {
        $other = Branch::create(['name' => 'Branch B', 'code' => 'BB', 'is_active' => true]);
        $this->c12('2026-10', ['prior_balance' => 0, 'late_interest' => 0]);
        $this->c12('2026-10', ['prior_balance' => 100], $other);
        $this->assertCount(0, $this->run_(InsuranceDebtProvider::class));

        $this->c12('2026-11', ['prior_balance' => -1]); // bản mới nhất của mỗi chi nhánh
        $this->c12('2026-11', ['prior_balance' => -1], $other);
        $this->assertCount(2, $this->run_(InsuranceDebtProvider::class));
        $this->assertCount(1, $this->run_(InsuranceDebtProvider::class, [], $this->scoped($this->branch)));
        $this->assertCount(0, $this->run_(InsuranceDebtProvider::class, [], $this->scoped($this->branch, ['view-payouts'])));
    }

    // ---- InsuranceChangeUnreportedProvider ---------------------------

    private function change(string $month = '2026-10', ?Branch $branch = null, array $o = []): InsuranceChangeReport
    {
        $e = $this->emp(['branch_id' => ($branch ?? $this->branch)->id]);

        return InsuranceChangeReport::create($o + ['branch_id' => ($branch ?? $this->branch)->id, 'employee_id' => $e->id, 'period_start' => $month.'-01', 'change_type' => 'new', 'to_salary' => self::BIG]);
    }

    private function dueDay(?int $day, ?Branch $branch = null): void
    {
        InsuranceUnitSetting::updateOrCreate(['branch_id' => ($branch ?? $this->branch)->id], ['payment_due_day' => $day, 'pay_in_lieu_mode' => 'none']);
    }

    public function test_unreported_changes_past_the_due_day_of_the_next_month_are_grouped_per_branch_and_month(): void
    {
        $this->dueDay(5);
        $this->change('2026-10');
        $this->change('2026-10');
        $this->change('2026-09');

        $tasks = $this->run_(InsuranceChangeUnreportedProvider::class)->keyBy('key');

        $this->assertCount(2, $tasks);
        $task = $tasks['insurance_change:'.$this->branch->id.':2026-10'];
        $this->assertSame('action', $task->severity);
        $this->assertStringContainsString('còn 2 biến động', $task->title);
        $this->assertSame('2026-11-05', $task->dueDate->toDateString());
        $this->assertStringContainsString('13 ngày', $task->description);
        $this->assertSame('view-insurance', $task->actionPermission);
        $this->assertNoMoney($task);
        $this->assertNotNull((new HrInboxService)->find($this->admin, $task->key));
    }

    public function test_reported_changes_or_not_yet_due_or_no_due_day_are_ignored(): void
    {
        $this->dueDay(5);
        $this->change('2026-10', null, ['reported_at' => now()]);
        $this->assertCount(0, $this->run_(InsuranceChangeUnreportedProvider::class));

        $this->change('2026-10');
        $this->dueDay(28); // 28/11 chưa tới hạn
        $this->assertCount(0, $this->run_(InsuranceChangeUnreportedProvider::class));

        $this->dueDay(null);
        $this->assertCount(0, $this->run_(InsuranceChangeUnreportedProvider::class));
    }

    public function test_unreported_changes_respect_permission_and_branch_scope(): void
    {
        $other = Branch::create(['name' => 'Branch B', 'code' => 'BB', 'is_active' => true]);
        $this->dueDay(5);
        $this->dueDay(5, $other);
        $this->change('2026-10');
        $this->change('2026-10', $other);

        $this->assertCount(2, $this->run_(InsuranceChangeUnreportedProvider::class));
        $this->assertCount(1, $this->run_(InsuranceChangeUnreportedProvider::class, [], $this->scoped($this->branch)));
        $this->assertCount(0, $this->run_(InsuranceChangeUnreportedProvider::class, [], $this->scoped($this->branch, ['view-payouts'])));
    }

    // ---- PartTimeInsuranceRequiredProvider ---------------------------

    private function threshold(?int $value = 3000000, ?Branch $branch = null): void
    {
        if ($value !== null) {
            PayrollParameter::create(['key' => 'insurance.part_time_min_salary', 'branch_id' => $branch?->id, 'value' => $value, 'effective_from' => '2025-01-01', 'legal_basis' => 'Thử nghiệm']);
        }
    }

    private function staffingLine(array $o = [], ?Branch $branch = null): PayrollStaffingLine
    {
        $branch ??= $this->branch;
        $sheet = PayrollStaffingSheet::firstOrCreate(['branch_id' => $branch->id, 'period_start' => '2026-11-01'], ['status' => 'draft', 'source' => 'manual']);
        $e = $this->emp(['branch_id' => $branch->id, 'employment_type' => 'part_time']);

        return PayrollStaffingLine::create($o + ['sheet_id' => $sheet->id, 'employee_id' => $e->id, 'base_salary' => self::BIG, 'insured_salary' => self::BIG,
            'is_insured' => false, 'employment_type' => 'part_time', 'contract_type' => 'part_time']);
    }

    public function test_part_time_over_the_threshold_without_insurance_is_reported_without_money(): void
    {
        $this->threshold(3000000);
        $line = $this->staffingLine();

        $tasks = $this->run_(PartTimeInsuranceRequiredProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame('part_time_insurance:'.$line->employee_id.':2026-11', $tasks[0]->key);
        $this->assertSame('urgent', $tasks[0]->severity);
        $this->assertSame($line->employee_id, $tasks[0]->employeeId);
        $this->assertNoMoney($tasks[0]);
        $this->assertNotNull((new HrInboxService)->find($this->admin, $tasks[0]->key));
    }

    public function test_part_time_contract_type_alone_is_enough(): void
    {
        $this->threshold(3000000);
        $this->staffingLine(['employment_type' => 'full_time', 'contract_type' => 'part_time']);

        $this->assertCount(1, $this->run_(PartTimeInsuranceRequiredProvider::class));
    }

    public function test_below_threshold_insured_or_full_time_is_not_reported(): void
    {
        $this->threshold(3000000);
        $this->staffingLine(['base_salary' => 2999999]);
        $this->staffingLine(['is_insured' => true]);
        $this->staffingLine(['employment_type' => 'full_time', 'contract_type' => 'fixed_12']);

        $this->assertCount(0, $this->run_(PartTimeInsuranceRequiredProvider::class));
    }

    public function test_missing_threshold_parameter_emits_nothing(): void
    {
        $this->staffingLine();

        $this->assertCount(0, $this->run_(PartTimeInsuranceRequiredProvider::class));
    }

    public function test_branch_specific_threshold_and_scope_are_respected(): void
    {
        $other = Branch::create(['name' => 'Branch B', 'code' => 'BB', 'is_active' => true]);
        $this->threshold(3000000);
        $this->threshold(self::BIG + 1, $other); // chi nhánh B đặt ngưỡng cao hơn lương
        $this->staffingLine();
        $this->staffingLine([], $other);

        $this->assertCount(1, $this->run_(PartTimeInsuranceRequiredProvider::class));
        $this->assertCount(1, $this->run_(PartTimeInsuranceRequiredProvider::class, [], $this->scoped($this->branch)));
        $this->assertCount(0, $this->run_(PartTimeInsuranceRequiredProvider::class, [], $this->scoped($this->branch, ['view-payouts'])));
    }

    public function test_all_four_providers_are_enabled_by_default_in_the_insurance_category(): void
    {
        $service = new HrInboxService;
        foreach ([InsuranceC12MismatchProvider::class, InsuranceDebtProvider::class, InsuranceChangeUnreportedProvider::class, PartTimeInsuranceRequiredProvider::class] as $class) {
            $provider = app($class);
            $this->assertTrue($service->effective($provider)['enabled'], $class);
            $this->assertSame('insurance', $provider->category());
            $this->assertContains($provider->type(), HrInboxService::KEY_PREFIXES);
        }
        $this->assertSame('Bảo hiểm', config('hr-inbox.categories.insurance'));
        $this->assertSame('view-insurance', config('hr-inbox.recurring_routes')['insurance.index']['permission']);
    }

    public function test_new_part_time_contract_types_alone_are_enough(): void
    {
        $this->threshold(3000000);
        $this->staffingLine(['employment_type' => 'full_time', 'contract_type' => 'part_time_fixed_12']);
        $this->staffingLine(['employment_type' => 'full_time', 'contract_type' => 'part_time_indefinite']);

        $this->assertCount(2, $this->run_(PartTimeInsuranceRequiredProvider::class));
    }
}
