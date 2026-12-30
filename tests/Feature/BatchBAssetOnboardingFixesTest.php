<?php

namespace Tests\Feature;

use App\Models\AssetAssignment;
use App\Models\AssetHandoverDocument;
use App\Models\Employee;
use App\Services\Hr\Assets\AssetAccess;
use App\Services\Hr\Assets\AssetHandoverService;
use App\Services\Hr\HrAccess;

/** Hồi quy lỗi Reviewer Đợt B (phần tài sản): NV xoá mềm, số phiếu va chạm. */
class BatchBAssetOnboardingFixesTest extends AssetTestCase
{
    private function holder(array $assetOverrides = [])
    {
        $e = $this->emp();
        $doc = app(AssetHandoverService::class)->handover($this->hr, $e, [$this->asset($assetOverrides)->id], ['issued_on' => '2026-11-10', 'condition_out' => 'Tốt']);

        return [$e, $doc];
    }

    public function test_soft_deleted_employee_can_still_return_assets_and_document_prints(): void
    {
        [$e, $handover] = $this->holder();
        $e->delete();
        $this->assertNull(Employee::find($e->id));

        $this->actingAs($this->hr)->post(route('asset-returns.store'), ['employee_id' => $e->id, 'assignment_ids' => [AssetAssignment::firstOrFail()->id],
            'returned_on' => '2026-11-17', 'condition_in' => 'Tốt', 'status_after' => 'stock'])->assertSessionHasNoErrors();

        $this->assertNotNull(AssetAssignment::firstOrFail()->returned_on);
        $return = AssetHandoverDocument::where('kind', 'return')->firstOrFail();
        $this->actingAs($this->hr)->get(route('asset-documents.print', $return))->assertOk();
        $this->actingAs($this->hr)->get(route('asset-documents.print', $handover))->assertOk();
    }

    public function test_soft_deleted_employee_out_of_branch_scope_is_still_forbidden(): void
    {
        $foreign = $this->emp(['branch_id' => $this->branchB->id, 'team_id' => null]);
        $doc = app(AssetHandoverService::class)->handover($this->hr, $foreign, [$this->asset(['branch_id' => $this->branchB->id])->id], ['issued_on' => '2026-11-10', 'condition_out' => 'Tốt']);
        $foreign->delete();

        $this->actingAs($this->manager)->get(route('asset-documents.print', $doc))->assertForbidden();
        $this->actingAs($this->manager)->post(route('asset-returns.store'), ['employee_id' => $foreign->id, 'assignment_ids' => [AssetAssignment::firstOrFail()->id],
            'returned_on' => '2026-11-17', 'condition_in' => 'Tốt', 'status_after' => 'stock'])->assertForbidden();
        $this->assertNull(AssetAssignment::firstOrFail()->returned_on);
    }

    public function test_hr_access_with_trashed_variant_only_when_asked(): void
    {
        $e = $this->emp();
        $e->delete();

        $this->assertFalse(app(HrAccess::class)->employees($this->hr)->whereKey($e->id)->exists());
        $this->assertTrue(app(HrAccess::class)->employees($this->hr, true)->whereKey($e->id)->exists());
    }

    public function test_doc_no_collision_is_retried_and_gives_a_fresh_number(): void
    {
        $e = $this->emp();
        $first = app(AssetHandoverService::class)->handover($this->hr, $e, [$this->asset()->id], ['issued_on' => '2026-11-10', 'condition_out' => 'Tốt']);

        // Mô phỏng giao dịch song song: lần đầu lấy đúng số đã bị chiếm, các lần sau lấy số thật.
        $service = new class(app(AssetAccess::class), $first->doc_no) extends AssetHandoverService
        {
            public int $calls = 0;

            public function __construct(AssetAccess $access, private string $taken)
            {
                parent::__construct($access);
            }

            public function nextDocNo(string $kind): string
            {
                return ++$this->calls === 1 ? $this->taken : parent::nextDocNo($kind);
            }
        };
        $second = $service->handover($this->hr, $e, [$this->asset()->id], ['issued_on' => '2026-11-10', 'condition_out' => 'Tốt']);

        $this->assertSame(2, $service->calls);
        $this->assertNotSame($first->doc_no, $second->doc_no);
        $this->assertSame('BG-202611-0002', $second->doc_no);
        $this->assertSame(2, AssetHandoverDocument::count());
    }

    public function test_doc_no_collision_gives_up_after_three_attempts(): void
    {
        $e = $this->emp();
        $first = app(AssetHandoverService::class)->handover($this->hr, $e, [$this->asset()->id], ['issued_on' => '2026-11-10', 'condition_out' => 'Tốt']);
        $service = new class(app(AssetAccess::class), $first->doc_no) extends AssetHandoverService
        {
            public function __construct(AssetAccess $access, private string $taken)
            {
                parent::__construct($access);
            }

            public function nextDocNo(string $kind): string
            {
                return $this->taken;
            }
        };

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        $service->handover($this->hr, $e, [$this->asset()->id], ['issued_on' => '2026-11-10', 'condition_out' => 'Tốt']);
    }
}
