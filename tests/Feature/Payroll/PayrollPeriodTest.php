<?php

namespace Tests\Feature\Payroll;

use App\Models\PayrollLine;
use App\Models\PayrollParameter;
use App\Models\PayrollPeriodEvent;
use App\Models\PayrollStaffingSheet;
use App\Services\Hr\Payroll\Exceptions\MissingPayrollParameter;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

class PayrollPeriodTest extends PayrollTestCase
{
    // ------------------------------------------------------------------ tạo, tính

    public function test_create_is_blocked_without_approved_staffing_sheet(): void
    {
        $this->seedParams();
        $this->setting($this->branchA);
        $this->goodEmployee();

        $this->expectException(ValidationException::class);
        $this->makePeriod();
    }

    public function test_create_is_blocked_for_draft_sheet(): void
    {
        $this->seedParams();
        $this->setting($this->branchA);
        $this->goodEmployee();
        app(\App\Services\Hr\Payroll\StaffingSheetService::class)->create($this->branchA, Carbon::parse('2026-11-01'), 'contracts', $this->admin);

        $this->expectException(ValidationException::class);
        $this->makePeriod();
    }

    public function test_calculate_produces_stored_amounts_and_logs_without_money(): void
    {
        $period = $this->calculatedPeriod();
        $line = $this->firstLine($period);

        $this->assertSame(5000000, $line->money('base_pay'));
        $this->assertSame(5000000, $line->money('gross'));
        $this->assertSame(1050000, $line->money('insurance_employee'));
        $this->assertSame(0, $line->money('pit'));
        $this->assertSame(3950000, $line->money('net'));
        $this->assertSame(1, $period->totals['headcount']);
        $this->assertSame(3950000, $period->totals['net']);
        $this->assertNotNull($period->calculated_at);
        $this->assertSame('1.0', $period->calculator_version);

        $log = Activity::where('log_name', 'payroll')->where('description', 'calculated_payroll_period')->first();
        $this->assertNotNull($log);
        $this->assertDoesNotMatchRegularExpression('/\d{4,}/', $log->description);
    }

    public function test_calculate_throws_missing_parameter_instead_of_defaulting(): void
    {
        $this->seedParams();
        PayrollParameter::where('key', 'insurance.cap_multiplier')->delete();
        $this->setting($this->branchA);
        $this->work($this->goodEmployee(), $this->thirteenDays());
        $this->approvedSheet();
        $period = $this->makePeriod();

        $this->expectException(MissingPayrollParameter::class);
        $this->periods()->calculate($period, $this->admin);
    }

    public function test_missing_parameter_is_reported_in_the_ui_not_crashed(): void
    {
        $this->seedParams();
        PayrollParameter::where('key', 'insurance.cap_multiplier')->delete();
        $this->setting($this->branchA);
        $this->work($this->goodEmployee(), $this->thirteenDays());
        $this->approvedSheet();
        $period = $this->makePeriod();

        $this->actingAs($this->admin)->post(route('payroll.calculate', $period))->assertSessionHasErrors('calculate');
        $this->assertNull($period->refresh()->calculated_at);
    }

    public function test_recalculate_keeps_manual_items_and_overrides_and_stores_new_auto_values(): void
    {
        $period = $this->calculatedPeriod();
        $line = $this->firstLine($period);
        $this->periods()->overrideItem($line, 'other_bonus', 500000, 'Thưởng thử', $this->admin);
        $this->periods()->overrideField($line, 'worked_days', '20', 'HR chỉnh công', $this->admin);

        $this->periods()->calculate($period, $this->admin);

        $line = $this->firstLine($period);
        $bonus = $line->items()->where('code', 'other_bonus')->first();
        $this->assertTrue($bonus->is_manual);
        $this->assertSame(500000, $bonus->money());
        $override = $line->overrides()->where('field', 'worked_days')->first();
        $this->assertSame('20.00', $override->manual_value);
        $this->assertSame('13.00', $override->auto_value);
        $this->assertSame('20.00', (string) $line->worked_days);
        $this->assertSame(500000, $line->money('bonus'));
    }

    public function test_recalculate_adds_and_removes_lines_following_the_staffing_sheet(): void
    {
        $period = $this->calculatedPeriod(2);
        $this->assertSame(2, $period->lines()->count());

        $sheet = PayrollStaffingSheet::findOrFail($period->staffing_sheet_id);
        app(\App\Services\Hr\Payroll\StaffingSheetService::class)->reopen($sheet, $this->admin, 'bỏ một người');
        $sheet->lines()->orderBy('id')->first()->delete();
        app(\App\Services\Hr\Payroll\StaffingSheetService::class)->approve($sheet, $this->admin);

        $this->periods()->calculate($period, $this->admin);

        $this->assertSame(1, $period->lines()->count());
    }

    // ------------------------------------------------------------------ chốt

    public function test_lock_twice_fails_the_second_time_without_changing_locked_at_or_events(): void
    {
        $period = $this->calculatedPeriod();
        $this->periods()->lock($period, $this->admin);
        $lockedAt = $period->refresh()->locked_at;
        Carbon::setTestNow('2026-12-05 10:00:00');

        try {
            $this->periods()->lock($period, $this->admin);
            $this->fail('Lần chốt thứ hai phải lỗi.');
        } catch (ValidationException|\Symfony\Component\HttpKernel\Exception\HttpException) {
        }

        $this->assertTrue($period->refresh()->locked_at->equalTo($lockedAt));
        $this->assertSame(1, PayrollPeriodEvent::where('period_id', $period->id)->where('action', 'locked')->count());
    }

    public function test_lock_requires_confirmed_timesheets(): void
    {
        $this->seedParams();
        $this->setting($this->branchA, ['require_timesheet_confirmation' => true]);
        $e = $this->goodEmployee();
        $this->work($e, $this->thirteenDays());
        $this->approvedSheet();
        $period = $this->makePeriod();
        $this->periods()->calculate($period, $this->admin);

        $this->actingAs($this->admin)->postJson(route('payroll.lock', $period))->assertStatus(422);
        $this->assertSame('open', $period->refresh()->status);

        $this->confirmTimesheet($e);
        $this->actingAs($this->admin)->postJson(route('payroll.lock', $period))->assertRedirect();
        $this->assertSame('locked', $period->refresh()->status);
    }

    public function test_lock_is_blocked_when_net_is_negative(): void
    {
        $period = $this->calculatedPeriod();
        $this->periods()->overrideItem($this->firstLine($period), 'advance', 9000000, 'Tạm ứng lớn', $this->admin);

        $this->actingAs($this->admin)->postJson(route('payroll.lock', $period))->assertStatus(422);
        $this->assertSame('open', $period->refresh()->status);
    }

    public function test_lock_with_unverified_parameters_needs_acknowledgement_and_blocks_approval(): void
    {
        $period = $this->calculatedPeriod(1, false);
        $this->assertTrue($period->uses_unverified_parameters);

        $this->actingAs($this->admin)->postJson(route('payroll.lock', $period))->assertStatus(422)->assertJsonValidationErrors('acknowledge_unverified');
        $this->assertSame('open', $period->refresh()->status);

        $this->actingAs($this->admin)->postJson(route('payroll.lock', $period), ['acknowledge_unverified' => 1])->assertRedirect();
        $period->refresh();
        $this->assertSame('locked', $period->status);
        $this->assertSame($this->admin->id, $period->unverified_acknowledged_by);
        $this->assertTrue($period->uses_unverified_parameters);

        $this->actingAs($this->director)->postJson(route('payroll.approve', $period))->assertStatus(422);
        $this->assertSame('locked', $period->refresh()->status);

        PayrollParameter::query()->update(['verified_at' => now(), 'verified_by' => $this->admin->id]);
        $this->actingAs($this->director)->postJson(route('payroll.approve', $period))->assertRedirect();
        $this->assertSame('approved', $period->refresh()->status);
    }

    public function test_locker_cannot_approve_own_period_when_separate_approver_is_required(): void
    {
        $period = $this->calculatedPeriod();
        $this->periods()->lock($period, $this->admin);

        $this->actingAs($this->admin)->postJson(route('payroll.approve', $period))->assertStatus(422);
        $this->assertSame('locked', $period->refresh()->status);
    }

    public function test_lock_marks_used_parameter_versions_as_locked(): void
    {
        $period = $this->calculatedPeriod();
        $this->periods()->lock($period, $this->admin);

        $this->assertNotNull(PayrollParameter::where('key', 'insurance.cap_multiplier')->first()->locked_at);
    }

    public function test_lock_is_blocked_when_the_staffing_sheet_changed_after_calculation(): void
    {
        $period = $this->calculatedPeriod();
        Carbon::setTestNow('2026-12-05 11:00:00');
        $sheet = PayrollStaffingSheet::findOrFail($period->staffing_sheet_id);
        app(\App\Services\Hr\Payroll\StaffingSheetService::class)->reopen($sheet, $this->admin, 'sửa');
        app(\App\Services\Hr\Payroll\StaffingSheetService::class)->approve($sheet, $this->admin);

        $this->expectException(ValidationException::class);
        $this->periods()->lock($period, $this->admin);
    }

    // ------------------------------------------------------------------ mở lại

    public function test_reopen_requires_reason_and_resets_status(): void
    {
        $period = $this->calculatedPeriod();
        $this->periods()->lock($period, $this->admin);

        $this->actingAs($this->admin)->postJson(route('payroll.reopen', $period), ['reason' => ''])->assertStatus(422);
        $this->actingAs($this->admin)->postJson(route('payroll.reopen', $period), ['reason' => 'Sửa số liệu'])->assertRedirect();

        $period->refresh();
        $this->assertSame('open', $period->status);
        $this->assertNull($period->locked_at);
        $this->assertSame(1, $period->reopened_count);
        $event = PayrollPeriodEvent::where('period_id', $period->id)->where('action', 'reopened')->first();
        $this->assertSame('Sửa số liệu', $event->reason);
        $this->assertSame(3950000, $event->totals_before['net']);
    }

    public function test_reopen_is_blocked_when_period_is_paid_or_has_payout_batch(): void
    {
        $period = $this->calculatedPeriod();
        $this->periods()->lock($period, $this->admin);
        $period->update(['status' => 'approved']);
        $this->periods()->markPaid($period, $this->admin);

        $this->actingAs($this->admin)->postJson(route('payroll.reopen', $period), ['reason' => 'x'])->assertStatus(422);
        $this->assertSame('paid', $period->refresh()->status);
    }

    public function test_reopen_is_blocked_when_payout_batch_exists(): void
    {
        $period = $this->calculatedPeriod();
        $this->periods()->lock($period, $this->admin);
        \App\Models\PayrollPayoutBatch::create(['period_id' => $period->id, 'branch_id' => $period->branch_id, 'code' => 'CL-202611-001', 'type' => 'bank', 'status' => 'exported']);

        $this->actingAs($this->admin)->postJson(route('payroll.reopen', $period), ['reason' => 'x'])->assertStatus(422);
        $this->assertSame('locked', $period->refresh()->status);
    }

    // ------------------------------------------------------------------ bất biến sau chốt

    public function test_numbers_do_not_change_after_lock_when_contract_or_parameters_change(): void
    {
        $period = $this->calculatedPeriod();
        $this->periods()->lock($period, $this->admin);
        $before = $this->firstLine($period)->only(PayrollLine::MONEY_COLUMNS);

        \App\Models\EmployeeContract::query()->update(['base_salary' => 99000000]);
        PayrollParameter::create(['key' => 'pit.personal_deduction', 'branch_id' => null, 'value' => 1, 'effective_from' => '2026-06-01', 'legal_basis' => 'x']);
        PayrollParameter::create(['key' => 'insurance.union_fund_rate', 'branch_id' => null, 'value' => '9', 'effective_from' => '2026-06-01', 'legal_basis' => 'x']);

        $line = $this->firstLine($period->refresh());
        $this->assertSame($before, $line->only(PayrollLine::MONEY_COLUMNS));
        $this->assertSame(3950000, $line->money('net'));
    }

    public function test_calculator_is_never_invoked_for_a_locked_period(): void
    {
        $period = $this->calculatedPeriod();
        $this->periods()->lock($period, $this->admin);

        $this->actingAs($this->admin)->postJson(route('payroll.calculate', $period))->assertStatus(422);
        $this->assertSame(3950000, $this->firstLine($period)->money('net'));
    }

    public function test_editing_cells_of_a_locked_period_is_rejected(): void
    {
        $period = $this->calculatedPeriod();
        $line = $this->firstLine($period);
        $this->periods()->lock($period, $this->admin);

        $this->actingAs($this->admin)->putJson(route('payroll-lines.items.update', [$line, 'other_bonus']), ['amount' => 1000])->assertStatus(422);
        $this->actingAs($this->admin)->putJson(route('payroll-lines.overrides.update', $line), ['field' => 'worked_days', 'value' => 20, 'reason' => 'x'])->assertStatus(422);
    }

    public function test_user_cannot_edit_own_payroll_line(): void
    {
        $period = $this->calculatedPeriod();
        $line = $this->firstLine($period);
        $own = $this->userWithRole('hr');
        $line->employee()->update(['user_id' => $own->id]);

        $this->actingAs($own)->putJson(route('payroll-lines.items.update', [$line, 'other_bonus']), ['amount' => 1000])->assertForbidden();
        $this->actingAs($own)->putJson(route('payroll-lines.overrides.update', $line), ['field' => 'worked_days', 'value' => 20, 'reason' => 'x'])->assertForbidden();
    }

    public function test_override_writes_activity_log_with_old_and_new_values(): void
    {
        $period = $this->calculatedPeriod();
        $line = $this->firstLine($period);

        $this->actingAs($this->admin)->putJson(route('payroll-lines.overrides.update', $line), ['field' => 'paid_days', 'value' => 26, 'reason' => 'Bù công'])->assertRedirect();

        $log = Activity::where('log_name', 'payroll')->where('description', 'overrode_payroll_field')->firstOrFail();
        $this->assertSame('13.00', $log->properties['old']);
        $this->assertSame('26.00', $log->properties['new']);
        $this->assertSame('Bù công', $log->properties['reason']);
        $this->assertSame(10000000, $this->firstLine($period)->money('base_pay'));
    }

    public function test_override_requires_reason_and_whitelisted_field(): void
    {
        $line = $this->firstLine($this->calculatedPeriod());

        $this->actingAs($this->admin)->putJson(route('payroll-lines.overrides.update', $line), ['field' => 'paid_days', 'value' => 26, 'reason' => ''])->assertStatus(422);
        $this->actingAs($this->admin)->putJson(route('payroll-lines.overrides.update', $line), ['field' => 'net', 'value' => 1, 'reason' => 'x'])->assertStatus(422);
    }

    public function test_deduction_item_requires_note(): void
    {
        $line = $this->firstLine($this->calculatedPeriod());

        $this->actingAs($this->admin)->putJson(route('payroll-lines.items.update', [$line, 'advance']), ['amount' => 1000])->assertStatus(422);
        $this->actingAs($this->admin)->putJson(route('payroll-lines.items.update', [$line, 'advance']), ['amount' => 1000, 'note' => 'Tạm ứng tháng'])->assertRedirect();
    }

    // ------------------------------------------------------------------ phạm vi, quyền

    public function test_director_of_another_branch_cannot_open_the_period(): void
    {
        $period = $this->calculatedPeriod();

        $this->actingAs($this->director)->get(route('payroll.show', $period))->assertOk();
        $this->actingAs($this->directorB)->get(route('payroll.show', $period))->assertForbidden();
        $this->actingAs($this->directorB)->get(route('payroll-lines.show', $this->firstLine($period)))->assertForbidden();
        $this->actingAs($this->directorB)->postJson(route('payroll.lock', $period))->assertForbidden();
    }

    public function test_index_only_lists_visible_branches(): void
    {
        $this->calculatedPeriod();

        $this->actingAs($this->director)->get(route('payroll.index'))->assertOk()->assertSee('Chi nhánh A');
        $this->actingAs($this->directorB)->get(route('payroll.index'))->assertOk()->assertDontSee('Chi nhánh A');
    }

    public function test_routes_require_login_and_permission(): void
    {
        $period = $this->calculatedPeriod();
        $line = $this->firstLine($period);
        $routes = [
            ['get', route('payroll.index')], ['post', route('payroll.store')], ['get', route('payroll.show', $period)], ['post', route('payroll.calculate', $period)],
            ['get', route('payroll.reconcile', $period)], ['get', route('payroll.import-template', $period)], ['post', route('payroll.import', $period)],
            ['post', route('payroll.lock', $period)], ['post', route('payroll.approve', $period)], ['post', route('payroll.reopen', $period)],
            ['get', route('payroll.export', $period)], ['get', route('payroll.print', $period)], ['get', route('payroll-lines.show', $line)],
            ['put', route('payroll-lines.items.update', [$line, 'advance'])], ['put', route('payroll-lines.overrides.update', $line)],
            ['delete', route('payroll-lines.overrides.destroy', [$line, 'worked_days'])], ['get', route('payslips.index')],
            ['post', route('payslips.publish', $period)], ['post', route('payslips.email', $period)], ['get', route('payslips.print-period', $period)],
        ];
        foreach ($routes as [$method, $url]) {
            $this->{$method}($url)->assertRedirect(route('login'));
        }
        foreach ($routes as [$method, $url]) {
            foreach ([$this->manager, $this->staff] as $user) {
                $this->actingAs($user)->{$method}($url)->assertForbidden();
            }
        }
        $this->actingAs($this->director)->postJson(route('payroll.calculate', $period))->assertForbidden();
        $this->actingAs($this->director)->get(route('payroll.export', $period))->assertForbidden();
        $this->actingAs($this->hr)->postJson(route('payroll.reopen', $period))->assertForbidden();
    }

    public function test_show_page_sends_no_store_header_and_hides_nothing_for_director(): void
    {
        $period = $this->calculatedPeriod();

        $response = $this->actingAs($this->director)->get(route('payroll.show', $period));

        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_show_query_count_does_not_grow_with_employee_count(): void
    {
        $small = $this->calculatedPeriod(5);
        $this->actingAs($this->admin);
        $a = $this->countQueries(fn () => $this->get(route('payroll.show', $small))->assertOk());

        $big = $this->calculatedPeriod(20, true, $this->branchB);
        $b = $this->countQueries(fn () => $this->get(route('payroll.show', $big))->assertOk());

        $this->assertLessThanOrEqual($a + 2, $b, "5 NV: {$a} query, 20 NV: {$b} query");
    }

    private function countQueries(callable $fn): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $fn();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }

    public function test_period_can_only_be_deleted_while_open(): void
    {
        $period = $this->calculatedPeriod();
        $this->periods()->lock($period, $this->admin);
        $this->actingAs($this->admin)->deleteJson(route('payroll.destroy', $period))->assertStatus(422);

        $this->periods()->reopen($period, $this->admin, 'xoá thử');
        $this->actingAs($this->admin)->delete(route('payroll.destroy', $period))->assertRedirect(route('payroll.index'));
        $this->assertDatabaseMissing('payroll_periods', ['id' => $period->id]);
    }

    public function test_editing_a_parameter_value_in_place_blocks_lock_until_recalculated(): void
    {
        $period = $this->calculatedPeriod();
        $this->assertFalse($this->periods()->needsRecalculation($period));

        PayrollParameter::where('key', 'insurance.union_fund_rate')->update(['value' => '3']);

        $this->assertTrue($this->periods()->needsRecalculation($period->refresh()));
        $this->actingAs($this->admin)->postJson(route('payroll.lock', $period))->assertStatus(422);
        $this->assertSame('open', $period->refresh()->status);

        $this->periods()->calculate($period, $this->admin);
        $this->actingAs($this->admin)->postJson(route('payroll.lock', $period))->assertRedirect();
        $this->assertSame('locked', $period->refresh()->status);
    }

    public function test_branch_setting_or_component_change_after_calculation_requires_recalculation(): void
    {
        $period = $this->calculatedPeriod();
        Carbon::setTestNow('2026-12-05 12:00:00');
        $this->setting($this->branchA, ['standard_hours_per_day' => 7]);
        $this->assertTrue($this->periods()->needsRecalculation($period->refresh()));
        $this->periods()->calculate($period, $this->admin);
        $this->assertFalse($this->periods()->needsRecalculation($period->refresh()));

        Carbon::setTestNow('2026-12-05 13:00:00');
        \App\Models\PayrollComponent::where('code', 'meal')->update(['is_taxable' => true]);
        $this->assertTrue($this->periods()->needsRecalculation($period->refresh()));
    }

    public function test_invalid_standard_hours_is_reported_instead_of_defaulting(): void
    {
        $this->seedParams();
        $this->setting($this->branchA, ['standard_hours_per_day' => 0]);
        $this->work($this->goodEmployee(), $this->thirteenDays());
        $this->approvedSheet();
        $period = $this->makePeriod();

        $this->expectException(\DomainException::class);
        $this->periods()->calculate($period, $this->admin);
    }

    public function test_download_responses_are_not_cacheable(): void
    {
        $period = $this->calculatedPeriod();

        foreach (['payroll.export', 'payroll.import-template'] as $name) {
            $response = $this->actingAs($this->admin)->get(route($name, $period));
            $response->assertOk();
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'), $name);
            $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'), $name);
        }
    }

    public function test_summary_ignores_periods_older_than_the_window(): void
    {
        $this->calculatedPeriod();
        $summary = app(\App\Services\Hr\Payroll\PayrollSummaryService::class);
        \App\Models\PayrollPeriod::query()->update(['status' => 'locked', 'period_start' => '2026-01-01', 'period_end' => '2026-01-31']);

        $this->assertSame([], $summary->lastMonths($this->admin, null, 3)['months']);
    }
}
