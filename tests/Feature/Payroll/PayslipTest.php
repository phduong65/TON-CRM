<?php

namespace Tests\Feature\Payroll;

use App\Mail\PayslipPublishedMail;
use App\Models\Notification;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\PayslipQuestion;
use App\Models\User;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\Mail;

class PayslipTest extends PayrollTestCase
{
    private User $owner;

    /** Kỳ đã duyệt với 2 nhân viên; $this->owner là tài khoản của nhân viên đầu tiên. */
    private function approvedPeriod(): PayrollPeriod
    {
        $period = $this->calculatedPeriod(2);
        $first = $period->lines()->orderBy('id')->first()->employee;
        $this->owner = $this->userWithRole('staff');
        $first->update(['user_id' => $this->owner->id, 'email' => 'nv1@example.test']);
        $this->periods()->lock($period, $this->admin);
        $this->periods()->approve($period, $this->director);

        return $period->refresh();
    }

    private function slipOf(PayrollPeriod $period, int $index = 0): Payslip
    {
        return Payslip::where('period_id', $period->id)->orderBy('id')->get()[$index];
    }

    public function test_publish_requires_approved_period(): void
    {
        $period = $this->calculatedPeriod();

        $this->actingAs($this->hr)->postJson(route('payslips.publish', $period))->assertStatus(422);
        $this->assertSame(0, Payslip::count());
    }

    public function test_publish_creates_slips_notifies_and_is_idempotent(): void
    {
        $period = $this->approvedPeriod();

        $this->actingAs($this->hr)->post(route('payslips.publish', $period))->assertRedirect();
        $this->assertSame(2, Payslip::count());
        $slip = $this->slipOf($period);
        $this->assertSame(1, $slip->version);
        $this->assertSame('2026-12-10', $slip->question_deadline->toDateString());
        $this->assertNotNull($slip->app_notified_at);

        $note = Notification::where('user_id', $this->owner->id)->where('type', 'payslip_published')->first();
        $this->assertNotNull($note);
        $this->assertDoesNotMatchRegularExpression('/\d{1,3}([.,]\d{3})+/', $note->title.' '.$note->body);

        $this->actingAs($this->hr)->post(route('payslips.publish', $period))->assertRedirect();
        $this->assertSame(2, Payslip::count());
        $this->assertSame(1, Notification::where('type', 'payslip_published')->where('user_id', $this->owner->id)->count());
    }

    public function test_republish_after_reopen_bumps_version(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));

        $this->periods()->reopen($period, $this->admin, 'sửa');
        $this->assertNotNull($this->slipOf($period)->refresh()->revoked_at);
        $this->periods()->calculate($period->refresh(), $this->admin);
        $this->periods()->lock($period->refresh(), $this->admin);
        $this->periods()->approve($period->refresh(), $this->director);
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));

        $slip = $this->slipOf($period)->refresh();
        $this->assertSame(2, $slip->version);
        $this->assertNull($slip->revoked_at);
        $this->assertSame(2, Payslip::count());
    }

    public function test_employee_sees_only_own_slip_and_others_get_404(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        $mine = $this->slipOf($period, 0);
        $theirs = $this->slipOf($period, 1);

        $this->actingAs($this->owner)->get(route('my-payslips.index'))->assertOk()->assertSee('Phiếu lương tháng 11/2026');
        $this->actingAs($this->owner)->get(route('my-payslips.show', $mine))->assertOk()->assertSee('Thực lĩnh');
        $this->actingAs($this->owner)->get(route('my-payslips.show', $theirs))->assertNotFound();
        $this->actingAs($this->owner)->get(route('my-payslips.print', $theirs))->assertNotFound();
        $this->actingAs($this->owner)->post(route('my-payslips.ask', $theirs), ['body' => 'Xin hỏi về phiếu'])->assertNotFound();
    }

    public function test_only_the_owner_increments_view_count(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        $mine = $this->slipOf($period, 0);

        $this->actingAs($this->hr)->get(route('payslips.show', $mine))->assertOk();
        $this->assertSame(0, $mine->refresh()->view_count);

        $this->actingAs($this->owner)->get(route('my-payslips.show', $mine))->assertOk();
        $this->actingAs($this->owner)->get(route('my-payslips.show', $mine))->assertOk();
        $mine->refresh();
        $this->assertSame(2, $mine->view_count);
        $this->assertNotNull($mine->first_viewed_at);
    }

    public function test_revoked_slip_is_hidden_from_employee(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        $mine = $this->slipOf($period, 0);
        $this->periods()->reopen($period, $this->admin, 'sửa');

        $this->actingAs($this->owner)->get(route('my-payslips.show', $mine))->assertNotFound();
        $this->actingAs($this->owner)->get(route('my-payslips.index'))->assertDontSee('Phát ngày');
    }

    public function test_question_flow_notifies_hr_and_answer_notifies_employee(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        $mine = $this->slipOf($period, 0);

        $this->actingAs($this->owner)->post(route('my-payslips.ask', $mine), ['body' => 'Vì sao thuế bằng 0?'])->assertRedirect();
        $question = PayslipQuestion::firstOrFail();
        $this->assertSame('open', $question->status);
        $this->assertTrue(Notification::where('user_id', $this->hr->id)->where('type', 'payslip_question')->exists());
        $this->assertFalse(Notification::where('user_id', $this->owner->id)->where('type', 'payslip_question')->exists());

        $this->actingAs($this->hr)->post(route('payslip-questions.answer', $question), ['answer' => 'Do giảm trừ gia cảnh.'])->assertRedirect();
        $this->assertSame('answered', $question->refresh()->status);
        $this->assertTrue(Notification::where('user_id', $this->owner->id)->where('type', 'payslip_answered')->exists());
    }

    public function test_question_is_blocked_after_deadline_or_revocation(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        $mine = $this->slipOf($period, 0);

        $mine->update(['question_deadline' => '2026-12-04']);
        $this->actingAs($this->owner)->postJson(route('my-payslips.ask', $mine), ['body' => 'Hỏi trễ hạn rồi'])->assertStatus(422);

        $mine->update(['question_deadline' => '2026-12-31', 'revoked_at' => now()]);
        $this->actingAs($this->owner)->postJson(route('my-payslips.ask', $mine), ['body' => 'Hỏi khi thu hồi'])->assertStatus(422);
        $this->assertSame(0, PayslipQuestion::count());
    }

    public function test_answering_needs_send_permission_and_branch_scope(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        $mine = $this->slipOf($period, 0);
        $this->actingAs($this->owner)->post(route('my-payslips.ask', $mine), ['body' => 'Câu hỏi thử nghiệm']);
        $question = PayslipQuestion::firstOrFail();

        $this->actingAs($this->owner)->postJson(route('payslip-questions.answer', $question), ['answer' => 'tự trả lời'])->assertForbidden();
        $this->actingAs($this->directorB)->postJson(route('payslip-questions.answer', $question), ['answer' => 'x'])->assertForbidden();
    }

    public function test_email_failure_of_one_person_does_not_break_the_batch(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        $this->slipOf($period, 1)->employee->update(['email' => 'nv2@example.test']);

        $calls = 0;
        $pending = \Mockery::mock(PendingMail::class);
        $pending->shouldReceive('send')->andReturnUsing(function () use (&$calls) {
            if (++$calls === 1) {
                throw new \RuntimeException('SMTP khong ket noi');
            }
        });
        Mail::shouldReceive('to')->andReturn($pending);

        $this->actingAs($this->hr)->post(route('payslips.email', $period))->assertRedirect();

        $this->assertSame(2, $calls);
        $failed = Payslip::whereNotNull('email_error')->first();
        $this->assertStringContainsString('SMTP', $failed->email_error);
        $this->assertNull($failed->emailed_at);
        $this->assertSame(1, Payslip::whereNotNull('emailed_at')->count());
    }

    public function test_email_without_address_is_recorded_as_error(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        Mail::fake();

        $this->actingAs($this->hr)->post(route('payslips.email', $period));

        Mail::assertSent(PayslipPublishedMail::class, 1);
        $this->assertSame(1, Payslip::whereNotNull('email_error')->count());
    }

    public function test_default_email_has_no_amounts_but_setting_can_include_them(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        $slip = $this->slipOf($period)->load(['employee', 'period', 'line']);

        $plain = (new PayslipPublishedMail($slip))->render();
        $this->assertStringNotContainsString('3.950.000', $plain);
        $this->assertStringContainsString(route('my-payslips.show', $slip), $plain);

        $with = (new PayslipPublishedMail($slip, true))->render();
        $this->assertStringContainsString('3.950.000', $with);
    }

    public function test_email_uses_setting_flag_for_amounts(): void
    {
        $period = $this->approvedPeriod();
        $this->setting($this->branchA, ['payslip_email_include_amounts' => true]);
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        Mail::fake();

        $this->actingAs($this->hr)->post(route('payslips.email', $period));

        Mail::assertSent(PayslipPublishedMail::class, fn ($m) => $m->includeAmounts === true);
    }

    public function test_payslip_card_hides_items_marked_not_shown_and_has_no_bank_account(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        $slip = $this->slipOf($period);
        $line = $slip->line;
        $snapshot = $line->snapshot;
        $snapshot['input']['items'][] = ['code' => 'secret_item', 'name' => 'Khoản ẩn', 'show_on_payslip' => false];
        $line->update(['snapshot' => $snapshot]);
        $line->items()->create(['code' => 'secret_item', 'name' => 'Khoản ẩn', 'group' => 'allowance', 'amount' => 1234567]);

        $this->actingAs($this->director)->get(route('payslips.show', $slip))->assertOk()->assertDontSee('Khoản ẩn')->assertDontSee('1.234.567')->assertDontSee('Số tài khoản');
    }

    public function test_hr_index_lists_counts_and_open_questions(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        $this->actingAs($this->owner)->post(route('my-payslips.ask', $this->slipOf($period), ), ['body' => 'Câu hỏi chờ trả lời']);

        $this->actingAs($this->hr)->get(route('payslips.index'))->assertOk()->assertSee('Câu hỏi chờ trả lời');
        $this->actingAs($this->hr)->get(route('payslips.print-period', $period))->assertOk()->assertSee('Phiếu lương tháng 11/2026');
    }

    public function test_export_requires_export_permission(): void
    {
        $period = $this->approvedPeriod();

        $this->actingAs($this->hr)->get(route('payroll.export', $period))->assertOk();
        $this->actingAs($this->admin)->get(route('payroll.export', $period))->assertOk();
        $this->actingAs($this->director)->get(route('payroll.export', $period))->assertForbidden();
        $this->assertSame('=cmd', ltrim(\App\Exports\PayrollPeriodExport::safe('=cmd'), "'"));
        $this->assertSame("'=cmd", \App\Exports\PayrollPeriodExport::safe('=cmd'));
    }

    public function test_email_twice_does_not_send_duplicates_and_respects_the_lock(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        $this->slipOf($period, 1)->employee->update(['email' => 'nv2@example.test']);
        Mail::fake();

        $this->actingAs($this->hr)->post(route('payslips.email', $period));
        $this->actingAs($this->hr)->post(route('payslips.email', $period));
        Mail::assertSent(PayslipPublishedMail::class, 2);

        $lock = \Illuminate\Support\Facades\Cache::lock('payslip-email:'.$period->id, 60);
        $this->assertTrue($lock->get());
        $this->actingAs($this->hr)->postJson(route('payslips.email', $period))->assertStatus(422);
        $lock->release();
    }

    public function test_answer_is_blocked_twice_and_after_revocation_and_logs_without_money(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        $mine = $this->slipOf($period, 0);
        $this->actingAs($this->owner)->post(route('my-payslips.ask', $mine), ['body' => 'Câu hỏi để trả lời']);
        $question = PayslipQuestion::firstOrFail();
        $this->assertTrue(\Spatie\Activitylog\Models\Activity::where('log_name', 'payroll')->where('description', 'asked_payslip_question')->exists());

        $this->actingAs($this->hr)->post(route('payslip-questions.answer', $question), ['answer' => 'Lần một']);
        $this->actingAs($this->hr)->postJson(route('payslip-questions.answer', $question), ['answer' => 'Lần hai'])->assertStatus(422);
        $this->assertSame('Lần một', $question->refresh()->answer);

        $second = PayslipQuestion::create(['payslip_id' => $mine->id, 'employee_id' => $mine->employee_id, 'body' => 'Hỏi thêm', 'status' => 'open']);
        $mine->update(['revoked_at' => now()]);
        $this->actingAs($this->hr)->postJson(route('payslip-questions.answer', $second), ['answer' => 'Không được'])->assertStatus(422);
        $this->assertSame('open', $second->refresh()->status);
    }

    public function test_print_period_requires_an_approved_period(): void
    {
        $period = $this->calculatedPeriod();

        $this->actingAs($this->hr)->get(route('payslips.print-period', $period))->assertStatus(422);
    }

    public function test_payslip_history_survives_when_its_line_is_removed(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        $mine = $this->slipOf($period, 0);
        $this->actingAs($this->owner)->post(route('my-payslips.ask', $mine), ['body' => 'Câu hỏi giữ lại']);

        $mine->line->delete();

        $mine->refresh();
        $this->assertNull($mine->payroll_line_id);
        $this->assertSame(1, PayslipQuestion::where('payslip_id', $mine->id)->count());
        $this->actingAs($this->owner)->get(route('my-payslips.show', $mine))->assertNotFound();
        $this->actingAs($this->hr)->get(route('payslips.show', $mine))->assertNotFound();
    }

    public function test_email_does_not_send_to_a_slip_revoked_midway(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        $this->slipOf($period, 1)->employee->update(['email' => 'nv2@example.test']);
        $second = $this->slipOf($period, 1);

        $calls = 0;
        $pending = \Mockery::mock(PendingMail::class);
        $pending->shouldReceive('send')->andReturnUsing(function () use (&$calls, $second) {
            $calls++;
            // Kỳ mở lại giữa chừng: phiếu thứ hai bị thu hồi sau khi danh sách đã nạp.
            Payslip::query()->whereKey($second->id)->update(['revoked_at' => now()]);
        });
        Mail::shouldReceive('to')->andReturn($pending);

        $this->actingAs($this->hr)->post(route('payslips.email', $period))->assertRedirect();

        $this->assertSame(1, $calls);
        $this->assertNull($second->fresh()->emailed_at);
    }

    public function test_payslips_tab_hides_view_button_for_slip_that_lost_its_line(): void
    {
        $period = $this->approvedPeriod();
        $this->actingAs($this->hr)->post(route('payslips.publish', $period));
        $orphan = $this->slipOf($period, 0);
        $kept = $this->slipOf($period, 1);
        $orphan->line->delete();

        $html = $this->actingAs($this->hr)->get(route('payroll.show', ['period' => $period, 'tab' => 'payslips']))->assertOk()->getContent();

        $this->assertStringContainsString('Đã mất dòng lương', $html);
        $this->assertStringNotContainsString(route('payslips.show', $orphan), $html);
        $this->assertStringContainsString(route('payslips.show', $kept), $html);
    }
}
