<?php

namespace Tests\Feature;

use App\Models\AssetAssignment;
use App\Models\ContractCompanySetting;
use App\Models\Employee;
use App\Services\Hr\Assets\AssetHandoverService;

class AssetDocumentPrintTest extends AssetTestCase
{
    private function document(?Employee $employee = null, array $assetOverrides = [])
    {
        return app(AssetHandoverService::class)->handover($this->hr, $employee ?? $this->emp(['name' => 'Nguyễn Người Nhận']), [$this->asset($assetOverrides + ['code' => 'IN-1', 'name' => 'Laptop để in', 'serial_no' => 'SN-IN-1', 'purchase_date' => '2026-05-10', 'useful_life_months' => 12, 'original_value' => 12000000])->id], ['issued_on' => '2026-11-10', 'condition_out' => 'Mới']);
    }

    public function test_print_page_renders_document_details(): void
    {
        ContractCompanySetting::create(['branch_id' => $this->branchA->id, 'company_name' => 'Công ty Đốm Sáng', 'address' => '1 Phố Thử', 'tax_number' => '0101010101']);
        $document = $this->document();

        $this->actingAs($this->hr)->get(route('asset-documents.print', $document))->assertOk()
            ->assertSee('BG-202611-0001')->assertSee('Biên bản bàn giao tài sản')->assertSee('Công ty Đốm Sáng')->assertSee('0101010101')
            ->assertSee('Nguyễn Người Nhận')->assertSee('IN-1')->assertSee('Laptop để in')->assertSee('SN-IN-1')->assertSee('Mới')
            ->assertSee('Bên giao')->assertSee('Bên nhận')->assertSee('window.print()', false)
            // 6 tháng tròn trên 12 tháng: còn một nửa nguyên giá
            ->assertSee('6.000.000');
    }

    public function test_print_page_for_return_document(): void
    {
        $e = $this->emp(['name' => 'Người trả máy']);
        $this->document($e);
        $returned = app(AssetHandoverService::class)->return($this->hr, $e, [AssetAssignment::firstOrFail()->id], ['returned_on' => '2026-11-17', 'condition_in' => 'Hỏng nhẹ', 'status_after' => 'repair']);

        $this->actingAs($this->hr)->get(route('asset-documents.print', $returned))->assertOk()->assertSee('TH-202611-0001')->assertSee('Biên bản thu hồi tài sản')->assertSee('Hỏng nhẹ');
    }

    public function test_manager_can_print_in_scope_but_gets_403_for_other_branch(): void
    {
        $inScope = $this->document();
        $foreign = $this->emp(['branch_id' => $this->branchB->id, 'team_id' => null, 'name' => 'Người chi nhánh B']);
        $outOfScope = app(AssetHandoverService::class)->handover($this->hr, $foreign, [$this->asset(['branch_id' => $this->branchB->id])->id], ['issued_on' => '2026-11-10', 'condition_out' => 'Tốt']);

        $this->actingAs($this->manager)->get(route('asset-documents.print', $inScope))->assertOk();
        $this->actingAs($this->manager)->get(route('asset-documents.print', $outOfScope))->assertForbidden();
        $this->actingAs($this->staff)->get(route('asset-documents.print', $inScope))->assertForbidden();
    }

    public function test_printing_is_logged(): void
    {
        $document = $this->document();
        $this->actingAs($this->hr)->get(route('asset-documents.print', $document))->assertOk();

        $this->assertSame(1, \Spatie\Activitylog\Models\Activity::where('description', 'printed_asset_document')->count());
    }
}
