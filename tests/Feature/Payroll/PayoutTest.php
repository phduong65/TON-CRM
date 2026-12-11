<?php

namespace Tests\Feature\Payroll;

use App\Models\EmployeeProfile;
use App\Models\PayrollLine;
use App\Models\PayrollPayoutBatch;
use App\Models\PayrollPayoutLine;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Services\Hr\Payroll\PayoutService;
use Database\Seeders\HrDotASampleSeeder;
use Database\Seeders\HrDotCSampleSeeder;
use Database\Seeders\PayoutPermissionsSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Activitylog\Models\Activity;

/** Bảng chi lương (M6d). Hôm nay = 2026-12-05; kỳ thử là tháng 11/2026 của chi nhánh A. Số tài khoản trong test là chuỗi giả. */
class PayoutTest extends PayrollTestCase
{
    private const ACCOUNT_A = '0011223344';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PayoutPermissionsSeeder::class);
    }

    private function payouts(): PayoutService
    {
        return app(PayoutService::class);
    }

    /** Kỳ đã duyệt với $n nhân viên có thực lĩnh dương. */
    private function approved(int $n = 3): PayrollPeriod
    {
        $period = $this->calculatedPeriod($n);
        $this->periods()->lock($period, $this->admin);
        $this->periods()->approve($period, $this->director);

        return $period->refresh();
    }

    private function profile(PayrollLine $line, array $o): void
    {
        EmployeeProfile::updateOrCreate(['employee_id' => $line->employee_id], $o);
    }

    /** Dòng 0: chuyển khoản có tài khoản; dòng 1: tiền mặt; dòng 2: chọn chuyển khoản nhưng thiếu số tài khoản. @return \Illuminate\Support\Collection<int, PayrollLine> */
    private function withProfiles(PayrollPeriod $period)
    {
        $lines = $period->lines()->orderBy('id')->get();
        $this->profile($lines[0], ['bank_name' => 'Ngân hàng X', 'bank_account' => self::ACCOUNT_A, 'bank_account_holder' => 'NGUYEN VAN A', 'bank_branch' => 'Hà Nội', 'salary_payment_method' => 'bank']);
        $this->profile($lines[1], ['salary_payment_method' => 'cash']);
        $this->profile($lines[2], ['salary_payment_method' => 'bank']);

        return $lines;
    }

    private function bankBatch(PayrollPeriod $period, ?User $actor = null): PayrollPayoutBatch
    {
        $lines = $this->withProfiles($period);

        return $this->payouts()->create($period, 'bank', [$lines[0]->id], $actor ?? $this->admin);
    }

    /** Đọc lại xlsx đã xuất. Đặt lại value binder toàn cục (export đã đặt binder của nó) để đọc đúng kiểu ô. */
    private function loadSheet(string $content): \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
    {
        \PhpOffice\PhpSpreadsheet\Cell\Cell::setValueBinder(new \PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder);
        $file = tempnam(sys_get_temp_dir(), 'payout').'.xlsx';
        file_put_contents($file, $content);
        $sheet = IOFactory::load($file)->getActiveSheet();
        @unlink($file);

        return $sheet;
    }

    private function user(array $permissions, ?\App\Models\Branch $branch = null): User
    {
        $u = User::factory()->create();
        $u->givePermissionTo($permissions);
        $this->grantHrAccess($u);
        if ($branch) {
            $this->inBranch($u, $branch);
            $u->givePermissionTo('view-hr-team');
        } else {
            $u->givePermissionTo('manage-hr-all-branches');
        }

        return $u;
    }

    // ---------------------------------------------------------------- lập lô

    public function test_cannot_create_batch_before_period_is_approved(): void
    {
        $period = $this->calculatedPeriod(1);
        $line = $this->firstLine($period);

        try {
            $this->payouts()->create($period, 'cash', [$line->id], $this->admin);
            $this->fail('Phải chặn khi kỳ chưa duyệt');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('period_id', $e->errors());
        }
        $this->actingAs($this->admin)->postJson(route('payouts.store'), ['period_id' => $period->id, 'type' => 'cash', 'line_ids' => [$line->id]])->assertStatus(422);
        $this->assertSame(0, PayrollPayoutBatch::count());
    }

    public function test_candidates_split_bank_and_cash_and_warn_about_missing_account(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);

        $rows = $this->payouts()->candidates($period)->keyBy(fn ($c) => $c['line']->id);

        $this->assertSame('bank', $rows[$lines[0]->id]['method']);
        $this->assertFalse($rows[$lines[0]->id]['missing_account']);
        $this->assertSame('cash', $rows[$lines[1]->id]['method']);
        $this->assertSame('bank', $rows[$lines[2]->id]['method']);
        $this->assertTrue($rows[$lines[2]->id]['missing_account']);
    }

    public function test_unset_method_follows_account_presence(): void
    {
        $period = $this->approved(2);
        $lines = $period->lines()->orderBy('id')->get();
        $this->profile($lines[0], ['bank_name' => 'NH', 'bank_account' => '12345678']);

        $rows = $this->payouts()->candidates($period)->keyBy(fn ($c) => $c['line']->id);

        $this->assertSame('bank', $rows[$lines[0]->id]['method']);
        $this->assertSame('cash', $rows[$lines[1]->id]['method']);
    }

    public function test_bank_batch_needs_an_account_but_cash_batch_accepts_that_line(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);

        try {
            $this->payouts()->create($period, 'bank', [$lines[0]->id, $lines[2]->id], $this->admin);
            $this->fail('Thiếu số tài khoản phải bị chặn');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Thiếu số tài khoản', $e->errors()['line_ids'][0]);
        }
        $this->assertSame(0, PayrollPayoutBatch::count());

        $cash = $this->payouts()->create($period, 'cash', [$lines[1]->id, $lines[2]->id], $this->admin);
        $this->assertSame(2, $cash->person_count);
        $this->assertNull(PayrollPayoutLine::where('batch_id', $cash->id)->first()->bank_account_last4);
    }

    public function test_a_payroll_line_cannot_be_in_two_active_batches(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);
        $this->payouts()->create($period, 'bank', [$lines[0]->id], $this->admin);

        try {
            $this->payouts()->create($period, 'cash', [$lines[0]->id, $lines[1]->id], $this->admin);
            $this->fail('Một dòng lương không được nằm ở hai bảng chi');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('đã nằm trong một bảng chi', $e->errors()['line_ids'][0]);
        }
        $this->assertSame(1, PayrollPayoutBatch::count());
        $this->assertSame(1, PayrollPayoutLine::count());
    }

    public function test_unique_index_blocks_double_payout_even_if_service_is_bypassed(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);
        $batch = $this->payouts()->create($period, 'bank', [$lines[0]->id], $this->admin);
        $other = PayrollPayoutBatch::create(['period_id' => $period->id, 'branch_id' => $period->branch_id, 'code' => 'CL-RAW-001', 'type' => 'cash', 'status' => 'draft']);

        $this->expectException(UniqueConstraintViolationException::class);
        PayrollPayoutLine::create(['batch_id' => $other->id, 'payroll_line_id' => $lines[0]->id, 'employee_id' => $lines[0]->employee_id, 'amount' => 1, 'active_line_key' => $lines[0]->id]);
        $this->assertNotNull($batch->id);
    }

    public function test_creating_twice_in_a_row_creates_only_one_batch(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);

        $this->actingAs($this->hr)->post(route('payouts.store'), ['period_id' => $period->id, 'type' => 'bank', 'line_ids' => [$lines[0]->id]])->assertRedirect();
        $this->actingAs($this->hr)->post(route('payouts.store'), ['period_id' => $period->id, 'type' => 'bank', 'line_ids' => [$lines[0]->id]])->assertSessionHasErrors('line_ids');

        $this->assertSame(1, PayrollPayoutBatch::count());
        $this->assertSame(1, PayrollPayoutLine::count());
    }

    public function test_batch_codes_are_sequential_per_month(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);

        $a = $this->payouts()->create($period, 'bank', [$lines[0]->id], $this->admin);
        $b = $this->payouts()->create($period, 'cash', [$lines[1]->id], $this->admin);

        $this->assertSame('CL-202611-001', $a->code);
        $this->assertSame('CL-202611-002', $b->code);
        $this->assertSame($period->lines()->whereKey($lines[0]->id)->first()->money('net'), $a->total());
    }

    public function test_void_releases_lines_and_allows_recreating(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);
        $line = $batch->lines()->first();

        $this->payouts()->void($batch, 'Nhập sai', $this->admin);

        $this->assertSame('void', $batch->fresh()->status);
        $this->assertNull($line->fresh()->active_line_key);
        $again = $this->payouts()->create($period, 'bank', [$line->payroll_line_id], $this->admin);
        $this->assertSame('draft', $again->status);
        $this->assertSame(1, PayrollPayoutLine::whereNotNull('active_line_key')->count());
    }

    public function test_void_needs_a_reason_and_paid_batch_cannot_be_voided(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);

        $this->actingAs($this->hr)->post(route('payouts.void', $batch), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->hr)->post(route('payouts.mark-paid', $batch))->assertRedirect();
        $this->actingAs($this->hr)->post(route('payouts.void', $batch), ['reason' => 'Muộn rồi'])->assertSessionHasErrors('status');

        $this->assertSame('paid', $batch->fresh()->status);
    }

    // ---------------------------------------------------------------- xuất file, mã hoá, nhật ký

    public function test_export_without_sensitive_permission_is_forbidden_even_with_export_permission(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);
        $exporter = $this->user(['view-payouts', 'export-payouts']);

        $this->assertFalse($exporter->can('view-sensitive-employee-data'));
        $this->actingAs($exporter)->post(route('payouts.export', $batch))->assertForbidden();
        $this->actingAs($this->director)->post(route('payouts.export', $batch))->assertForbidden();
        $this->assertSame('draft', $batch->fresh()->status);
    }

    public function test_export_contains_decrypted_account_numeric_amount_and_marks_exported(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);
        $net = $batch->lines()->first()->amountMoney();

        $response = $this->actingAs($this->hr)->post(route('payouts.export', $batch))->assertOk();

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('chi-luong-'.$batch->code.'.xlsx', (string) $response->headers->get('Content-Disposition'));
        $sheet = $this->loadSheet($response->getContent());

        $this->assertSame('Số tiền', $sheet->getCell('F1')->getValue());
        $this->assertSame('NGUYEN VAN A', $sheet->getCell('B2')->getValue());
        $this->assertSame(self::ACCOUNT_A, (string) $sheet->getCell('C2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
        $this->assertSame('Ngân hàng X', $sheet->getCell('D2')->getValue());
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('F2')->getDataType());
        $this->assertEquals($net, $sheet->getCell('F2')->getValue());
        $this->assertSame('Luong T11/2026 '.$batch->lines()->first()->employee->code, $sheet->getCell('G2')->getValue());
        $this->assertSame('exported', $batch->fresh()->status);
        $this->assertNotNull($batch->fresh()->exported_at);
    }

    public function test_export_neutralises_formula_injection_in_text_cells(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);
        $this->profile($lines[0], ['bank_account_holder' => '=HYPERLINK("http://x")', 'bank_branch' => '+cmd']);
        $batch = $this->payouts()->create($period, 'bank', [$lines[0]->id], $this->admin);

        $response = $this->actingAs($this->admin)->post(route('payouts.export', $batch))->assertOk();
        $sheet = $this->loadSheet($response->getContent());

        $this->assertSame("'=HYPERLINK(\"http://x\")", $sheet->getCell('B2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B2')->getDataType());
        $this->assertSame("'+cmd", $sheet->getCell('E2')->getValue());
    }

    public function test_export_rejects_cash_and_void_batches(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);
        $cash = $this->payouts()->create($period, 'cash', [$lines[1]->id], $this->admin);
        $bank = $this->payouts()->create($period, 'bank', [$lines[0]->id], $this->admin);
        $this->payouts()->void($bank, 'Huỷ', $this->admin);

        $this->actingAs($this->admin)->post(route('payouts.export', $cash))->assertStatus(422);
        $this->actingAs($this->admin)->post(route('payouts.export', $bank))->assertStatus(422);
    }

    public function test_bank_data_is_encrypted_in_database_and_snapshot_survives_profile_edits(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);
        $line = $batch->lines()->first();

        $raw = DB::table('payroll_payout_lines')->where('id', $line->id)->first();
        foreach (['bank_account', 'bank_name', 'account_holder'] as $column) {
            $this->assertNotNull($raw->$column);
            $this->assertStringNotContainsString('0011223344', (string) $raw->$column);
            $this->assertStringNotContainsString('NGUYEN', (string) $raw->$column);
            $this->assertStringNotContainsString('Ngân hàng X', (string) $raw->$column);
        }
        $this->assertSame('3344', $raw->bank_account_last4);
        $this->assertSame(self::ACCOUNT_A, $line->fresh()->bank_account);

        EmployeeProfile::where('employee_id', $line->employee_id)->first()->update(['bank_account' => '9999999999', 'bank_name' => 'Ngân hàng Y', 'bank_account_holder' => 'KHAC']);

        $fresh = $line->fresh();
        $this->assertSame(self::ACCOUNT_A, $fresh->bank_account);
        $this->assertSame('Ngân hàng X', $fresh->bank_name);
        $this->assertSame('NGUYEN VAN A', $fresh->account_holder);
    }

    public function test_activity_log_never_contains_account_numbers_or_holder(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);
        $this->actingAs($this->hr)->post(route('payouts.export', $batch))->assertOk();
        $this->actingAs($this->hr)->post(route('payouts.mark-paid', $batch))->assertRedirect();

        $events = Activity::query()->where('log_name', 'payroll')->whereIn('description', ['created_payout_batch', 'exported_payout_batch', 'paid_payout_batch'])->get();
        $this->assertCount(3, $events);
        foreach ($events as $event) {
            $json = json_encode($event->properties);
            $this->assertStringNotContainsString('0011223344', $json);
            $this->assertStringNotContainsString('NGUYEN', $json);
            $this->assertSame($batch->code, $event->properties['batch_code']);
            $this->assertSame((int) $period->branch_id, (int) $event->properties['branch_id']);
            $this->assertSame(1, $event->properties['person_count']);
        }
    }

    // ---------------------------------------------------------------- hiển thị, che số tài khoản

    public function test_screen_masks_account_without_sensitive_permission(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);

        $html = $this->actingAs($this->director)->get(route('payouts.show', $batch))->assertOk()->getContent();
        $this->assertStringContainsString('****3344', $html);
        $this->assertStringNotContainsString(self::ACCOUNT_A, $html);
        $this->assertStringNotContainsString('NGUYEN VAN A', $html);
        $this->assertStringNotContainsString(route('payouts.export', $batch), $html);

        // Người có quyền nhạy cảm cũng thấy che mặc định; chỉ nút "Hiện số tài khoản" (POST, có audit) mới hiện đầy đủ.
        $masked = $this->actingAs($this->hr)->get(route('payouts.show', $batch))->assertOk()->getContent();
        $this->assertStringContainsString('****3344', $masked);
        $this->assertStringNotContainsString(self::ACCOUNT_A, $masked);
        $this->assertStringContainsString(route('payouts.reveal', $batch), $masked);
        $this->assertStringContainsString(route('payouts.export', $batch), $masked);
        $this->assertStringContainsString('no-store', (string) $this->get(route('payouts.show', $batch))->headers->get('Cache-Control'));
    }

    public function test_reveal_shows_full_account_and_is_audited_without_the_number(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);

        $response = $this->actingAs($this->hr)->post(route('payouts.reveal', $batch))->assertOk();
        $this->assertStringContainsString(self::ACCOUNT_A, $response->getContent());
        $this->assertStringContainsString('NGUYEN VAN A', $response->getContent());
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $log = Activity::query()->where('log_name', 'payroll')->where('description', 'revealed_payout_accounts')->get();
        $this->assertCount(1, $log);
        $this->assertSame($batch->code, $log[0]->properties['batch_code']);
        $this->assertSame((int) $period->branch_id, (int) $log[0]->properties['branch_id']);
        $this->assertStringNotContainsString('0011223344', json_encode($log[0]->properties));
        $this->assertStringNotContainsString('NGUYEN', json_encode($log[0]->properties));

        // Không có quyền nhạy cảm: 403 và không có log mới.
        $this->actingAs($this->director)->post(route('payouts.reveal', $batch))->assertForbidden();
        $this->assertSame(1, Activity::query()->where('description', 'revealed_payout_accounts')->count());
    }

    public function test_director_can_view_payouts_but_cannot_create_export_or_see_accounts(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);

        $this->assertTrue($this->director->can('view-payouts'));
        $this->assertFalse($this->director->can('view-sensitive-employee-data'));
        $this->actingAs($this->director)->get(route('payouts.index'))->assertOk()->assertSee($batch->code);
        $this->actingAs($this->director)->post(route('payouts.export', $batch))->assertForbidden();
        $this->actingAs($this->director)->post(route('payouts.mark-paid', $batch))->assertForbidden();
        $this->actingAs($this->director)->post(route('payouts.void', $batch), ['reason' => 'x'])->assertForbidden();
    }

    public function test_cash_print_has_signature_column_and_no_bank_data(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);
        $cash = $this->payouts()->create($period, 'cash', [$lines[1]->id], $this->admin);
        $bank = $this->payouts()->create($period, 'bank', [$lines[0]->id], $this->admin);

        $response = $this->actingAs($this->director)->get(route('payouts.print', $cash))->assertOk()->assertSee('Ký nhận')->assertSee($cash->code);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString(self::ACCOUNT_A, $response->getContent());
        $this->actingAs($this->director)->get(route('payouts.print', $bank))->assertStatus(422);
    }

    // ---------------------------------------------------------------- chi xong, mở lại kỳ

    public function test_paying_every_line_moves_the_period_to_paid(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);
        $bank = $this->payouts()->create($period, 'bank', [$lines[0]->id], $this->admin);
        $cash = $this->payouts()->create($period, 'cash', [$lines[1]->id, $lines[2]->id], $this->admin);

        $this->payouts()->markPaid($bank, $this->admin);
        $this->assertSame('approved', $period->fresh()->status);

        $this->payouts()->markPaid($cash, $this->admin);
        $this->assertSame('paid', $period->fresh()->status);
        $this->assertNotNull($period->fresh()->paid_at);
        $this->assertSame(0, PayrollPayoutLine::where('batch_id', $cash->id)->whereNull('received_at')->count());
    }

    public function test_period_is_not_paid_while_some_line_has_no_paid_batch(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);
        $bank = $this->payouts()->create($period, 'bank', [$lines[0]->id], $this->admin);
        $this->payouts()->create($period, 'cash', [$lines[1]->id], $this->admin);

        $this->payouts()->markPaid($bank, $this->admin);

        $this->assertSame('approved', $period->fresh()->status);
        $this->assertSame(['payable' => 3, 'assigned' => 2, 'paid' => 1], $this->payouts()->progress($period));
    }

    public function test_mark_paid_twice_is_rejected(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);

        $this->actingAs($this->hr)->post(route('payouts.mark-paid', $batch))->assertRedirect();
        $this->actingAs($this->hr)->post(route('payouts.mark-paid', $batch))->assertSessionHasErrors('status');
    }

    public function test_reopen_is_blocked_when_a_batch_is_exported_or_paid(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);
        $this->payouts()->markExported($batch, $this->admin);

        try {
            $this->periods()->reopen($period, $this->admin, 'Sai số');
            $this->fail('Phải chặn mở lại khi có bảng chi đã xuất');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('bảng chi lương', $e->errors()['reason'][0]);
        }
        $this->assertSame('approved', $period->fresh()->status);

        $this->payouts()->void($batch->fresh(), 'Huỷ để mở lại', $this->admin, true);
        $this->periods()->reopen($period, $this->admin, 'Sai số');
        $this->assertSame('open', $period->fresh()->status);
    }

    public function test_reopen_is_blocked_when_a_batch_is_paid(): void
    {
        $period = $this->approved(1);
        $line = $this->firstLine($period);
        $batch = $this->payouts()->create($period, 'cash', [$line->id], $this->admin);
        $this->payouts()->markPaid($batch, $this->admin);

        $this->expectException(ValidationException::class);
        $this->periods()->reopen($period, $this->admin, 'x');
    }

    public function test_reopen_voids_draft_batches_and_recalculation_still_works(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);

        $this->periods()->reopen($period, $this->admin, 'Chỉnh số');

        $this->assertSame('void', $batch->fresh()->status);
        $this->assertSame(0, PayrollPayoutLine::whereNotNull('active_line_key')->count());
        $this->periods()->calculate($period->fresh(), $this->admin);
        $this->assertSame(3, $period->fresh()->lines()->count());
    }

    public function test_period_with_a_payout_batch_cannot_be_deleted(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);
        $this->periods()->reopen($period, $this->admin, 'Chỉnh số');
        $this->assertSame('void', $batch->fresh()->status);

        $this->expectException(ValidationException::class);
        $this->periods()->destroy($period->fresh(), $this->admin);
    }

    // ---------------------------------------------------------------- tiền mặt

    public function test_cash_received_per_person_and_not_after_paid(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);
        $cash = $this->payouts()->create($period, 'cash', [$lines[1]->id, $lines[2]->id], $this->admin);
        $row = $cash->lines()->orderBy('id')->first();

        $this->actingAs($this->hr)->put(route('payout-lines.received', $row), ['received' => 1])->assertRedirect();
        $this->assertNotNull($row->fresh()->received_at);
        $this->actingAs($this->hr)->put(route('payout-lines.received', $row), ['received' => 0])->assertRedirect();
        $this->assertNull($row->fresh()->received_at);

        $this->payouts()->markPaid($cash, $this->admin);
        $this->actingAs($this->hr)->put(route('payout-lines.received', $row), ['received' => 0])->assertSessionHasErrors('status');
        $this->assertNotNull($row->fresh()->received_at);
    }

    public function test_received_is_rejected_for_bank_batches(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);

        $this->actingAs($this->hr)->put(route('payout-lines.received', $batch->lines()->first()), ['received' => 1])->assertSessionHasErrors('type');
    }

    // ---------------------------------------------------------------- phân quyền, phạm vi

    public function test_routes_redirect_guests_and_forbid_users_without_permission(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);
        $cash = $this->payouts()->create($period, 'cash', [$lines[1]->id], $this->admin);
        $row = $cash->lines()->first();
        $routes = [
            ['get', route('payouts.index')], ['get', route('payouts.show', $cash)], ['post', route('payouts.export', $cash)], ['post', route('payouts.reveal', $cash)], ['get', route('payouts.print', $cash)],
            ['post', route('payouts.store')], ['post', route('payouts.mark-paid', $cash)], ['post', route('payouts.void', $cash)], ['put', route('payout-lines.received', $row)],
        ];

        foreach ($routes as [$method, $url]) {
            $this->{$method}($url)->assertRedirect(route('login'));
        }
        foreach ([$this->manager, $this->staff] as $user) {
            foreach ($routes as [$method, $url]) {
                $this->actingAs($user)->{$method}($url)->assertForbidden();
            }
        }
        $this->assertSame('draft', $cash->fresh()->status);
    }

    public function test_branch_scope_blocks_users_of_another_branch(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);
        $cash = $this->payouts()->create($period, 'cash', [$lines[1]->id], $this->admin);
        $bank = $this->payouts()->create($period, 'bank', [$lines[0]->id], $this->admin);
        $row = $cash->lines()->first();
        $outsider = $this->user(['view-payouts', 'create-payouts', 'export-payouts', 'view-sensitive-employee-data'], $this->branchB);

        $this->actingAs($this->directorB)->get(route('payouts.show', $bank))->assertForbidden();
        $this->actingAs($this->directorB)->get(route('payouts.print', $cash))->assertForbidden();
        $this->actingAs($outsider)->get(route('payouts.show', $bank))->assertForbidden();
        $this->actingAs($outsider)->post(route('payouts.export', $bank))->assertForbidden();
        $this->actingAs($outsider)->get(route('payouts.print', $cash))->assertForbidden();
        $this->actingAs($outsider)->post(route('payouts.mark-paid', $cash))->assertForbidden();
        $this->actingAs($outsider)->post(route('payouts.void', $cash), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($outsider)->put(route('payout-lines.received', $row), ['received' => 1])->assertForbidden();
        $this->actingAs($outsider)->post(route('payouts.store'), ['period_id' => $period->id, 'type' => 'cash', 'line_ids' => [$lines[2]->id]])->assertForbidden();
        $this->actingAs($outsider)->get(route('payouts.index'))->assertOk()->assertDontSee($cash->code);
        $this->actingAs($this->director)->get(route('payouts.show', $bank))->assertOk();
    }

    public function test_store_rejects_lines_from_another_period(): void
    {
        $period = $this->approved(1);
        $other = PayrollLine::create(['period_id' => $this->makePeriodElsewhere()->id, 'employee_id' => $this->emp()->id, 'net' => 1000000]);

        $this->actingAs($this->hr)->post(route('payouts.store'), ['period_id' => $period->id, 'type' => 'cash', 'line_ids' => [$other->id]])->assertSessionHasErrors('line_ids');
        $this->assertSame(0, PayrollPayoutBatch::count());
    }

    private function makePeriodElsewhere(): PayrollPeriod
    {
        return PayrollPeriod::create(['branch_id' => $this->branchB->id, 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'status' => 'approved',
            'staffing_sheet_id' => \App\Models\PayrollStaffingSheet::create(['branch_id' => $this->branchB->id, 'period_start' => '2026-11-01', 'status' => 'approved', 'source' => 'manual'])->id]);
    }

    public function test_seeder_grants_permissions_to_expected_roles(): void
    {
        $this->seed(PayoutPermissionsSeeder::class);
        $this->seed(PayoutPermissionsSeeder::class);

        foreach (['admin', 'hr', 'director'] as $role) {
            $this->assertTrue(\Spatie\Permission\Models\Role::findByName($role)->hasPermissionTo('view-payouts'), $role);
        }
        foreach (['admin', 'hr'] as $role) {
            $this->assertTrue(\Spatie\Permission\Models\Role::findByName($role)->hasPermissionTo('create-payouts'));
            $this->assertTrue(\Spatie\Permission\Models\Role::findByName($role)->hasPermissionTo('export-payouts'));
        }
        $this->assertFalse(\Spatie\Permission\Models\Role::findByName('director')->hasPermissionTo('create-payouts'));
        $this->assertFalse(\Spatie\Permission\Models\Role::findByName('director')->hasPermissionTo('view-sensitive-employee-data'));
        foreach (['manager', 'staff'] as $role) {
            $this->assertFalse(\Spatie\Permission\Models\Role::findByName($role)->hasPermissionTo('view-payouts'));
        }
        $this->assertSame(3, \Spatie\Permission\Models\Permission::whereIn('name', PayoutPermissionsSeeder::PERMISSIONS)->count());
    }

    // ---------------------------------------------------------------- số query cố định

    public function test_query_count_of_index_and_show_does_not_grow_with_batch_size(): void
    {
        $period = $this->approved(3);
        $lines = $this->withProfiles($period);
        $batch = $this->payouts()->create($period, 'bank', [$lines[0]->id], $this->admin);
        $this->actingAs($this->hr);
        $this->get(route('payouts.index', ['period' => $period->id]))->assertOk();
        $this->get(route('payouts.show', $batch))->assertOk();

        $count = function () use ($batch, $period) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('payouts.index', ['period' => $period->id]))->assertOk();
            $this->get(route('payouts.show', $batch))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $small = $count();

        for ($i = 0; $i < 12; $i++) {
            $e = $this->emp();
            $line = PayrollLine::create(['period_id' => $period->id, 'employee_id' => $e->id, 'employee_code' => $e->code, 'employee_name' => $e->name, 'net' => 1000000]);
            EmployeeProfile::create(['employee_id' => $e->id, 'bank_name' => 'NH', 'bank_account' => 'ACC'.$i.'0000', 'salary_payment_method' => 'bank']);
            PayrollPayoutLine::create(['batch_id' => $batch->id, 'payroll_line_id' => $line->id, 'employee_id' => $e->id, 'amount' => 1000000, 'bank_account' => 'ACC'.$i.'0000',
                'bank_account_last4' => '0000', 'active_line_key' => $line->id]);
        }
        $large = $count();

        $this->assertSame($small, $large, "3 dòng: {$small} query, 15 dòng: {$large} query");
    }

    // ---------------------------------------------------------------- hồ sơ nhân viên

    public function test_payout_profile_fields_are_sensitive_and_encrypted(): void
    {
        $employee = $this->emp();
        $payload = ['code' => $employee->code, 'name' => $employee->name, 'branch_id' => $this->branchA->id, 'team_id' => $employee->team_id, 'employment_type' => 'full_time',
            'bank_name' => 'NH A', 'bank_account' => '123456', 'bank_account_holder' => 'CHU TK', 'bank_branch' => 'CN 1', 'salary_payment_method' => 'bank'];

        $this->manager->givePermissionTo('edit-hr-profiles');
        $this->grantHrAccess($this->manager);
        $this->actingAs($this->manager)->put(route('employees.update', $employee), $payload)
            ->assertSessionHasErrors(['bank_account_holder', 'bank_branch', 'salary_payment_method']);
        $this->assertNull($employee->fresh()->hrProfile);

        $this->actingAs($this->hr)->put(route('employees.update', $employee), $payload)->assertSessionHasNoErrors();
        $profile = $employee->fresh()->hrProfile;
        $this->assertSame('CHU TK', $profile->bank_account_holder);
        $this->assertSame('bank', $profile->salary_payment_method);
        $raw = DB::table('employee_profiles')->where('employee_id', $employee->id)->first();
        $this->assertNotSame('CHU TK', $raw->bank_account_holder);
        $this->assertArrayNotHasKey('bank_account_holder', $profile->toArray());
        $this->assertArrayNotHasKey('salary_payment_method', $profile->toArray());

        $this->actingAs($this->hr)->put(route('employees.update', $employee), ['salary_payment_method' => 'crypto'] + $payload)->assertSessionHasErrors('salary_payment_method');
    }

    // ---------------------------------------------------------------- seeder mẫu

    public function test_sample_seeder_adds_fake_bank_profiles_and_skips_batches_when_period_is_not_approved(): void
    {
        $this->seed(HrDotASampleSeeder::class);
        $this->seed(HrDotCSampleSeeder::class);

        $marked = EmployeeProfile::query()->whereNotNull('bank_name')->get()->filter(fn ($p) => str_contains($p->bank_name, '[MẪU-M6D]'));
        $this->assertGreaterThanOrEqual(1, $marked->count());
        $this->assertSame(1, EmployeeProfile::where('salary_payment_method', 'cash')->count());
        $this->assertSame(0, PayrollPayoutBatch::count(), 'Kỳ mẫu chưa duyệt nên không lập bảng chi');

        $count = EmployeeProfile::count();
        $this->seed(HrDotCSampleSeeder::class);
        $this->assertSame($count, EmployeeProfile::count());
    }

    public function test_sample_seeder_builds_draft_batches_when_period_is_approved_and_is_idempotent(): void
    {
        $this->seed(HrDotASampleSeeder::class);
        $this->seed(HrDotCSampleSeeder::class);
        $period = PayrollPeriod::firstOrFail();
        $period->lines()->update(['net' => 5000000]);
        $period->update(['status' => 'approved']);

        $this->seed(HrDotCSampleSeeder::class);

        $this->assertGreaterThanOrEqual(1, PayrollPayoutBatch::where('status', 'draft')->count());
        $this->assertSame(0, PayrollPayoutLine::whereNotNull('active_line_key')->whereNotIn('payroll_line_id', $period->lines()->pluck('id'))->count());
        $batches = PayrollPayoutBatch::count();
        $this->seed(HrDotCSampleSeeder::class);
        $this->assertSame($batches, PayrollPayoutBatch::count());
    }

    // ---------------------------------------------------------------- vòng review 1

    /** Kỳ đã chi trả hết (mọi dòng nằm trong lô đã chi). */
    private function paidPeriod(): PayrollPeriod
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);
        $bank = $this->payouts()->create($period, 'bank', [$lines[0]->id], $this->admin);
        $cash = $this->payouts()->create($period, 'cash', [$lines[1]->id, $lines[2]->id], $this->admin);
        $this->payouts()->markPaid($bank, $this->admin);
        $this->payouts()->markPaid($cash, $this->admin);
        $this->assertSame('paid', $period->fresh()->status);

        return $period->fresh();
    }

    public function test_paid_period_can_still_publish_payslips_and_resend_failed_emails(): void
    {
        $period = $this->paidPeriod();

        $this->actingAs($this->hr)->post(route('payslips.publish', $period))->assertRedirect();
        $this->assertSame(3, \App\Models\Payslip::where('period_id', $period->id)->count());

        \Illuminate\Support\Facades\Mail::fake();
        $this->actingAs($this->hr)->post(route('payslips.email', $period))->assertRedirect();
        $this->assertSame(3, \App\Models\Payslip::where('period_id', $period->id)->whereNotNull('email_error')->count(), 'Không có email nên lỗi được ghi nhận');

        $slip = \App\Models\Payslip::where('period_id', $period->id)->orderBy('id')->first();
        $slip->employee->update(['email' => 'resend@example.test']);
        $this->actingAs($this->hr)->post(route('payslips.email', $period))->assertRedirect();
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\PayslipPublishedMail::class, 1);
        $this->assertNotNull($slip->fresh()->emailed_at);

        $html = $this->actingAs($this->hr)->get(route('payroll.show', ['period' => $period, 'tab' => 'payslips']))->assertOk()->getContent();
        $this->assertStringContainsString(route('payslips.publish', $period), $html);
        $this->assertStringContainsString(route('payslips.email', $period), $html);
        $this->actingAs($this->hr)->get(route('payslips.print-period', $period))->assertOk();
    }

    public function test_payslips_are_still_blocked_for_open_or_locked_periods(): void
    {
        $period = $this->calculatedPeriod(1);

        $this->actingAs($this->hr)->postJson(route('payslips.publish', $period))->assertStatus(422);
        $this->actingAs($this->hr)->postJson(route('payslips.email', $period))->assertStatus(422);
    }

    /** @return array{0: int, 1: int} chỉ số truy vấn đầu tiên đọc bảng kỳ và bảng lô */
    private function firstReads(callable $fn): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $fn();
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        $find = function (string $table) use ($queries) {
            foreach ($queries as $i => $sql) {
                if (str_starts_with(ltrim($sql), 'select') && str_contains($sql, 'from "'.$table.'"')) {
                    return $i;
                }
            }

            return PHP_INT_MAX;
        };

        return [$find('payroll_periods'), $find('payroll_payout_batches')];
    }

    public function test_every_batch_operation_reads_and_locks_the_period_before_the_batch(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);
        $b1 = $this->payouts()->create($period, 'bank', [$lines[0]->id], $this->admin);

        $ops = [
            'markExported' => fn () => $this->payouts()->markExported($b1, $this->admin),
            'void' => fn () => $this->payouts()->void($b1, 'Huỷ thử', $this->admin, true),
        ];
        foreach ($ops as $name => $op) {
            [$periodAt, $batchAt] = $this->firstReads($op);
            $this->assertLessThan($batchAt, $periodAt, "{$name}: phải đọc/khoá kỳ trước lô");
        }

        $again = $this->payouts()->create($period, 'bank', [$lines[0]->id], $this->admin);
        $fresh = $period->fresh();
        [$periodAt, $batchAt] = $this->firstReads(fn () => $this->periods()->reopen($fresh, $this->admin, 'Chỉnh số'));
        $this->assertLessThan($batchAt, $periodAt, 'reopen: phải khoá kỳ trước lô');
        $this->assertSame('void', $again->fresh()->status);
    }

    public function test_mark_paid_reads_and_locks_the_period_before_the_batch(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);
        $cash = $this->payouts()->create($period, 'cash', [$lines[1]->id], $this->admin);

        [$periodAt, $batchAt] = $this->firstReads(fn () => $this->payouts()->markPaid($cash, $this->admin));

        $this->assertLessThan($batchAt, $periodAt);
    }

    public function test_reopen_cannot_win_against_a_batch_whose_status_changed_after_it_was_loaded(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);
        $stale = PayrollPayoutBatch::find($batch->id); // trạng thái trong bộ nhớ: draft
        $this->payouts()->markExported($batch, $this->admin);

        $this->assertSame('draft', $stale->status);
        try {
            $this->periods()->reopen($period->fresh(), $this->admin, 'Sai số');
            $this->fail('Kỳ có lô đã xuất không được mở lại');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }
        $this->assertSame('approved', $period->fresh()->status);
        $this->assertSame('exported', $batch->fresh()->status);

        // Ngược lại: thao tác trên bản cũ trong bộ nhớ vẫn dựa trên trạng thái thật trong DB.
        $this->payouts()->void($batch->fresh(), 'Ngân hàng chưa xử lý', $this->admin, true);
        try {
            $this->payouts()->markPaid($stale, $this->admin);
            $this->fail('Lô đã huỷ không đánh dấu đã chi được');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
    }

    public function test_batch_operations_check_the_period_status_inside_the_lock(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);
        $period->update(['status' => 'open']); // kỳ bị mở lại ngoài luồng

        foreach ([fn () => $this->payouts()->markExported($batch, $this->admin), fn () => $this->payouts()->markPaid($batch, $this->admin),
            fn () => $this->payouts()->void($batch, 'x', $this->admin)] as $op) {
            try {
                $op();
                $this->fail('Kỳ không còn đã duyệt thì không thao tác lô được');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('status', $e->errors());
            }
        }
        $this->assertSame('draft', $batch->fresh()->status);
        $this->assertNull($batch->fresh()->exported_at);
    }

    public function test_payout_lines_of_a_void_batch_survive_when_their_payroll_line_is_deleted(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);
        $payoutLine = $batch->lines()->first();
        $this->periods()->reopen($period, $this->admin, 'Chỉnh số');

        PayrollLine::query()->whereKey($payoutLine->payroll_line_id)->delete();

        $kept = $payoutLine->fresh();
        $this->assertNotNull($kept);
        $this->assertNull($kept->payroll_line_id);
        $this->assertNull($kept->active_line_key);
        $this->assertSame(self::ACCOUNT_A, $kept->bank_account);
        $this->assertSame('void', $batch->fresh()->status);
        $this->actingAs($this->hr)->get(route('payouts.show', $batch))->assertOk()->assertSee('****3344');
        $this->actingAs($this->hr)->post(route('payouts.reveal', $batch))->assertOk()->assertSee(self::ACCOUNT_A);
        $this->assertSame(0, $this->payouts()->candidates($period->fresh())->filter(fn ($c) => $c['batch_code'] !== null)->count());
    }

    public function test_export_is_post_only_and_get_changes_nothing(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);

        $this->actingAs($this->hr)->get('/payouts/'.$batch->id.'/export')->assertStatus(405);
        $this->assertSame('draft', $batch->fresh()->status);
        $this->assertSame(0, Activity::where('description', 'exported_payout_batch')->count());

        $this->actingAs($this->hr)->post(route('payouts.export', $batch))->assertOk();
        $this->assertSame('exported', $batch->fresh()->status);

        $html = $this->actingAs($this->hr)->get(route('payouts.show', $batch))->getContent();
        $this->assertMatchesRegularExpression('#<form method="POST" action="'.preg_quote(route('payouts.export', $batch), '#').'"[^>]*>\s*<input type="hidden" name="_token"#', $html);
    }

    public function test_voiding_an_exported_batch_needs_the_not_processed_confirmation(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);
        $this->payouts()->markExported($batch, $this->admin);

        $html = $this->actingAs($this->hr)->get(route('payouts.show', $batch))->getContent();
        $this->assertStringContainsString('chi trùng', $html);
        $this->assertStringContainsString('confirm_not_processed', $html);

        $this->actingAs($this->hr)->post(route('payouts.void', $batch), ['reason' => 'Nhầm'])->assertSessionHasErrors('confirm_not_processed');
        $this->assertSame('exported', $batch->fresh()->status);

        $this->actingAs($this->hr)->post(route('payouts.void', $batch), ['reason' => 'Nhầm', 'confirm_not_processed' => '1'])->assertRedirect(route('payouts.index'));
        $this->assertSame('void', $batch->fresh()->status);
        $this->assertSame('exported', Activity::where('description', 'voided_payout_batch')->first()->properties['was_status']);
    }

    public function test_voiding_a_draft_batch_does_not_need_the_confirmation(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);

        $this->assertStringNotContainsString('confirm_not_processed', $this->actingAs($this->hr)->get(route('payouts.show', $batch))->getContent());
        $this->actingAs($this->hr)->post(route('payouts.void', $batch), ['reason' => 'Nhầm'])->assertRedirect();
        $this->assertSame('void', $batch->fresh()->status);
    }

    public function test_reopen_modal_states_how_many_draft_batches_will_be_voided(): void
    {
        $period = $this->approved();
        $lines = $this->withProfiles($period);
        $this->payouts()->create($period, 'bank', [$lines[0]->id], $this->admin);
        $this->payouts()->create($period, 'cash', [$lines[1]->id], $this->admin);

        $html = $this->actingAs($this->admin)->get(route('payroll.show', $period))->assertOk()->getContent();
        $this->assertStringContainsString('<strong>2</strong> bảng chi lương nháp sẽ bị huỷ khi mở lại', $html);

        $batch = PayrollPayoutBatch::first();
        $this->payouts()->markExported($batch, $this->admin);
        $html = $this->actingAs($this->admin)->get(route('payroll.show', $period))->getContent();
        $this->assertStringContainsString('<strong>1</strong> bảng chi lương nháp', $html);
        $this->assertStringContainsString('đã xuất file hoặc đã chi nên chưa thể mở lại', $html);
    }

    public function test_bank_account_input_is_normalised_and_validated_only_when_changed(): void
    {
        $employee = $this->emp();
        $payload = fn (string $account) => ['code' => $employee->code, 'name' => $employee->name, 'branch_id' => $this->branchA->id, 'team_id' => $employee->team_id,
            'employment_type' => 'full_time', 'bank_account' => $account];

        foreach (['ab', 'abc!', str_repeat('1', 31), 'số 123456'] as $bad) {
            $this->actingAs($this->hr)->put(route('employees.update', $employee), $payload($bad))->assertSessionHasErrors('bank_account');
        }
        $this->assertNull($employee->fresh()->hrProfile);

        $this->actingAs($this->hr)->put(route('employees.update', $employee), $payload('  0011 2233-44  '))->assertSessionHasNoErrors();
        $this->assertSame('00112233-44', $employee->fresh()->hrProfile->bank_account);

        // Dữ liệu cũ không khớp quy tắc vẫn lưu lại được khi người dùng không đổi trường này.
        EmployeeProfile::where('employee_id', $employee->id)->first()->update(['bank_account' => 'TK cu!']);
        $this->actingAs($this->hr)->put(route('employees.update', $employee), $payload('TK cu!'))->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->put(route('employees.update', $employee), $payload('khac!'))->assertSessionHasErrors('bank_account');
    }

    public function test_service_void_rechecks_exported_status_after_locking(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);
        $stale = PayrollPayoutBatch::findOrFail($batch->id); // request đã nạp lô lúc còn nháp
        $this->payouts()->markExported($batch, $this->admin); // người khác xuất file giữa bước kiểm và bước khoá

        try {
            $this->payouts()->void($stale, 'Nhầm', $this->admin);
            $this->fail('Lô đã xuất mà chưa xác nhận thì không được huỷ');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('confirm_not_processed', $e->errors());
        }
        $this->assertSame('exported', $batch->fresh()->status);

        $this->payouts()->void($stale, 'Nhầm', $this->admin, true);
        $this->assertSame('void', $batch->fresh()->status);
    }

    public function test_reveal_and_export_routes_are_throttled(): void
    {
        $period = $this->approved();
        $batch = $this->bankBatch($period);
        $this->actingAs($this->hr);
        for ($i = 0; $i < 30; $i++) {
            $this->post(route('payouts.reveal', $batch))->assertOk();
        }
        $this->post(route('payouts.reveal', $batch))->assertStatus(429);
    }
}
