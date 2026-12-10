<?php

namespace Tests\Feature\Insurance;

use App\Models\InsuranceC12Record;
use App\Models\InsuranceChangeReport;
use App\Models\InsuranceMonthlyLine;
use App\Models\PayrollPeriod;
use App\Services\Hr\Insurance\C12ReconciliationService;
use App\Services\Hr\Insurance\InsuranceListService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

/** Nhập tay mẫu C12 kèm file private và đối soát với danh sách đóng BHXH của hệ thống. */
class InsuranceC12Test extends InsuranceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** Kỳ đã chốt 2 người + số liệu hệ thống của kỳ. @return array{0: PayrollPeriod, 1: array<string, int>} */
    private function locked(): array
    {
        $period = $this->lockedPeriod(2);
        $t = app(InsuranceListService::class)->fundTotals(InsuranceMonthlyLine::query()->where('period_id', $period->id));

        return [$period, $t];
    }

    private function form(array $t, array $o = [], bool $update = false): array
    {
        $scope = $update ? [] : ['branch_id' => $this->branchA->id, 'month' => '2026-11'];

        return $o + $scope + ['unit_code' => 'U-001', 'headcount' => $t['headcount'],
            'insured_salary_fund' => $t['insured_salary_fund'], 'amount_due' => $t['total'], 'prior_balance' => 0, 'late_interest' => 0,
            'file' => UploadedFile::fake()->create('c12.pdf', 120, 'application/pdf'), '_modal' => 'create-c12'];
    }

    private function store(array $t, array $o = [], $user = null)
    {
        return $this->actingAs($user ?? $this->hr)->post(route('insurance.c12.store'), $this->form($t, $o));
    }

    public function test_matching_c12_is_matched_and_the_file_is_stored_privately(): void
    {
        [, $t] = $this->locked();
        $this->tolerance();

        $this->store($t)->assertSessionHasNoErrors()->assertRedirect();

        $record = InsuranceC12Record::firstOrFail();
        $this->assertSame('matched', $record->match_status);
        $this->assertNull($record->mismatches);
        $this->assertSame('c12.pdf', $record->file_name);
        $this->assertStringStartsWith('insurance/c12/', $record->file_path);
        Storage::disk('local')->assertExists($record->file_path);
        Storage::disk('public')->assertMissing($record->file_path);
        $this->assertArrayNotHasKey('file_path', $record->toArray());
        $this->assertSame('U-001', $record->unit_code);
        $this->assertSame($this->hr->id, (int) $record->entered_by);
    }

    public function test_one_mismatching_item_is_flagged_and_listed(): void
    {
        [, $t] = $this->locked();
        $this->tolerance();

        $this->store($t, ['headcount' => $t['headcount'] + 1])->assertSessionHasNoErrors();

        $record = InsuranceC12Record::firstOrFail();
        $this->assertSame('mismatched', $record->match_status);
        $this->assertCount(1, $record->mismatches);
        $this->assertSame('headcount', $record->mismatches[0]['field']);
        $this->assertSame(1, $record->mismatches[0]['diff']);
        $this->actingAs($this->hr)->get(route('insurance.c12.index'))->assertOk()->assertSee('Số lao động tham gia')->assertSee('Lệch');
    }

    public function test_money_difference_inside_tolerance_matches_and_outside_does_not(): void
    {
        [, $t] = $this->locked();
        $this->tolerance(1000);

        $this->store($t, ['amount_due' => $t['total'] + 1000]);
        $this->assertSame('matched', InsuranceC12Record::firstOrFail()->match_status);

        $record = InsuranceC12Record::firstOrFail();
        $this->actingAs($this->hr)->put(route('insurance.c12.update', $record), $this->form($t, ['amount_due' => $t['total'] + 1001, 'file' => null, '_modal' => 'edit-c12'], true))
            ->assertSessionHasNoErrors();
        $record->refresh();
        $this->assertSame('mismatched', $record->match_status);
        $this->assertSame(['amount_due'], collect($record->mismatches)->pluck('field')->all());
    }

    public function test_missing_tolerance_parameter_reports_it_instead_of_using_a_default(): void
    {
        [, $t] = $this->locked();

        $response = $this->store($t, ['amount_due' => $t['total'] + 999999]);

        $record = InsuranceC12Record::firstOrFail();
        $this->assertSame('unchecked', $record->match_status);
        $result = app(C12ReconciliationService::class)->compare($record);
        $this->assertSame('unchecked', $result['status']);
        $this->assertNull($result['tolerance']);
        $this->assertStringContainsString('insurance.c12_tolerance', $result['message']);
        $response->assertSessionHas('success', fn ($m) => str_contains($m, 'ngưỡng'));
        $this->assertSame([], $result['mismatches']);
    }

    public function test_unlocked_month_cannot_be_reconciled(): void
    {
        $this->tolerance();
        $this->calculatedPeriod(1); // chưa chốt

        $this->store(['headcount' => 1, 'insured_salary_fund' => 1, 'total' => 1]);

        $record = InsuranceC12Record::firstOrFail();
        $this->assertSame('unchecked', $record->match_status);
        $this->assertStringContainsString('chưa chốt', app(C12ReconciliationService::class)->compare($record)['message']);
    }

    public function test_locking_the_period_later_reconciles_an_existing_c12(): void
    {
        $this->tolerance();
        $period = $this->calculatedPeriod(2);
        $this->periods()->lock($period, $this->admin);
        $t = app(InsuranceListService::class)->fundTotals(InsuranceMonthlyLine::query()->where('period_id', $period->id));
        $this->periods()->reopen($period->refresh(), $this->admin, 'Sửa');
        $this->store($t);
        $this->assertSame('unchecked', InsuranceC12Record::firstOrFail()->match_status);

        $this->periods()->calculate($period->refresh(), $this->admin);
        $this->periods()->lock($period->refresh(), $this->admin);

        $this->assertSame('matched', InsuranceC12Record::firstOrFail()->match_status);
    }

    public function test_compare_lists_insured_employees_whose_increase_was_not_reported(): void
    {
        [, $t] = $this->locked();
        $this->tolerance();
        $e = $this->employeeIn($this->branchA);
        $new = InsuranceChangeReport::create(['branch_id' => $this->branchA->id, 'employee_id' => $e->id, 'period_start' => '2026-11-01', 'change_type' => 'new']);
        $this->store($t);

        $record = InsuranceC12Record::firstOrFail();
        $this->assertSame([$e->id], collect(app(C12ReconciliationService::class)->compare($record)['unreported'])->pluck('employee_id')->all());

        $new->update(['reported_at' => now()]);
        $this->assertSame([], app(C12ReconciliationService::class)->compare($record)['unreported']);
    }

    public function test_debt_is_flagged_for_negative_balance_or_late_interest(): void
    {
        [, $t] = $this->locked();
        $this->tolerance();
        $this->store($t, ['prior_balance' => '-500000']);
        $record = InsuranceC12Record::firstOrFail();

        $this->assertTrue($record->hasDebt());
        $this->assertTrue(app(C12ReconciliationService::class)->compare($record)['debt']);
        $record->update(['prior_balance' => 0, 'late_interest' => 10000]);
        $this->assertTrue($record->fresh()->hasDebt());
        $record->update(['late_interest' => 0]);
        $this->assertFalse($record->fresh()->hasDebt());
    }

    public function test_money_may_be_typed_with_thousand_separators(): void
    {
        [, $t] = $this->locked();
        $this->tolerance();
        $this->store($t, ['insured_salary_fund' => number_format($t['insured_salary_fund'], 0, ',', '.'), 'amount_due' => number_format($t['total'], 0, ',', '.')])->assertSessionHasNoErrors();

        $this->assertSame('matched', InsuranceC12Record::firstOrFail()->match_status);
    }

    public function test_wrong_file_type_is_rejected_with_422(): void
    {
        [, $t] = $this->locked();
        $this->actingAs($this->hr);

        $exe = UploadedFile::fake()->create('c12.exe', 10, 'application/x-msdownload');
        $this->postJson(route('insurance.c12.store'), $this->form($t, ['file' => $exe]))->assertStatus(422)->assertJsonValidationErrors('file');
        // Đuôi .pdf nhưng nội dung là văn bản: loại thật theo nội dung mới tính.
        $path = tempnam(sys_get_temp_dir(), 'c12');
        file_put_contents($path, 'day khong phai la pdf');
        $fake = new UploadedFile($path, 'c12.pdf', 'application/pdf', null, true); // UploadedFile thật: loại file lấy theo nội dung
        $this->postJson(route('insurance.c12.store'), $this->form($t, ['file' => $fake]))->assertStatus(422)->assertJsonValidationErrors('file');
        $this->postJson(route('insurance.c12.store'), $this->form($t, ['file' => UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')]))->assertStatus(422)->assertJsonValidationErrors('file');
        $this->postJson(route('insurance.c12.store'), $this->form($t, ['file' => null]))->assertStatus(422)->assertJsonValidationErrors('file');

        $this->assertSame(0, InsuranceC12Record::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_invalid_numbers_are_rejected(): void
    {
        [, $t] = $this->locked();
        $this->actingAs($this->hr);

        foreach (['headcount' => '-1', 'amount_due' => '-5', 'insured_salary_fund' => 'abc', 'late_interest' => '-1'] as $field => $bad) {
            $this->postJson(route('insurance.c12.store'), $this->form($t, [$field => $bad]))->assertStatus(422)->assertJsonValidationErrors($field);
        }
        $this->assertSame(0, InsuranceC12Record::count());
    }

    public function test_second_record_for_the_same_branch_and_month_is_refused(): void
    {
        [, $t] = $this->locked();
        $this->store($t)->assertSessionHasNoErrors();

        $this->store($t)->assertSessionHasErrors('month');

        $this->assertSame(1, InsuranceC12Record::count());
        $this->assertCount(1, Storage::disk('local')->allFiles(), 'File của lần nhập bị từ chối không được để lại');
    }

    public function test_update_keeps_history_in_the_activity_log_and_replaces_the_file(): void
    {
        [, $t] = $this->locked();
        $this->tolerance();
        $this->store($t, ['headcount' => 7]);
        $record = InsuranceC12Record::firstOrFail();
        $oldPath = $record->file_path;

        $this->actingAs($this->hr)->put(route('insurance.c12.update', $record), $this->form($t, ['headcount' => 9,
            'file' => UploadedFile::fake()->create('moi.png', 50, 'image/png'), '_modal' => 'edit-c12', 'note' => 'Sửa lại'], true))->assertSessionHasNoErrors();

        $record->refresh();
        $this->assertSame(9, $record->headcount);
        $this->assertSame('moi.png', $record->file_name);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($record->file_path);
        $log = Activity::where('log_name', 'insurance')->where('description', 'updated_insurance_c12')->firstOrFail();
        $this->assertSame(7, (int) $log->properties['old']['headcount']);
        $this->assertSame(9, (int) $log->properties['new']['headcount']);
        $this->assertSame($this->branchA->id, (int) $log->properties['branch_id']);
        $this->assertTrue($log->properties['file_replaced']);
        // Không được đổi chi nhánh/tháng khi sửa.
        $this->actingAs($this->hr)->putJson(route('insurance.c12.update', $record), $this->form($t, ['branch_id' => $this->branchB->id, 'file' => null]))->assertStatus(422);
    }

    public function test_download_needs_view_insurance_and_branch_scope(): void
    {
        [, $t] = $this->locked();
        $this->store($t);
        $record = InsuranceC12Record::firstOrFail();

        $response = $this->actingAs($this->director)->get(route('insurance.c12.download', $record))->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->actingAs($this->hr)->get(route('insurance.c12.download', $record))->assertOk();
        $this->actingAs($this->directorB)->get(route('insurance.c12.download', $record))->assertForbidden();
        $this->actingAs($this->manager)->get(route('insurance.c12.download', $record))->assertForbidden();
        $this->actingAs($this->staff)->get(route('insurance.c12.download', $record))->assertForbidden();
        auth()->logout();
        $this->get(route('insurance.c12.download', $record))->assertRedirect(route('login'));
    }

    public function test_download_without_a_file_is_404(): void
    {
        $record = InsuranceC12Record::create(['branch_id' => $this->branchA->id, 'period_start' => '2026-11-01', 'headcount' => 1]);
        $this->actingAs($this->admin)->get(route('insurance.c12.download', $record))->assertNotFound();
    }

    public function test_hostile_client_file_name_is_neutralised(): void
    {
        [, $t] = $this->locked();
        $this->store($t, ['file' => UploadedFile::fake()->create('..\\..\\evil"/x.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();
        $record = InsuranceC12Record::firstOrFail();

        $this->assertStringNotContainsString('/', $record->file_name);
        $this->assertStringNotContainsString('"', $record->file_name);
        $this->assertStringNotContainsString('..', $record->file_path);
    }
}
