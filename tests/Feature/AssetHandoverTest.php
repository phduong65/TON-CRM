<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetHandoverDocument;
use App\Models\User;
use App\Services\Hr\Assets\AssetHandoverService;
use Carbon\Carbon;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class AssetHandoverTest extends AssetTestCase
{
    public function test_return_saves_item_details_and_protects_photo(): void
    {
        Storage::fake('local');
        $employee = $this->emp();
        $asset = $this->asset();
        $this->give($employee, $asset);
        $assignment = AssetAssignment::where('asset_id', $asset->id)->firstOrFail();

        $this->actingAs($this->hr)->post(route('asset-returns.store'), $this->returnPayload($employee->id, [$assignment->id], [
            'conditions' => [$assignment->id => 'Hỏng nhẹ'],
            'percentages' => [$assignment->id => 75],
            'descriptions' => [$assignment->id => 'Trầy góc'],
            'photos' => [$assignment->id => UploadedFile::fake()->image('asset.jpg')],
        ]))->assertSessionHasNoErrors();

        $assignment->refresh();
        $this->assertSame('Hỏng nhẹ', $assignment->condition_in);
        $this->assertSame(75, (int) $assignment->return_percentage);
        $this->assertSame('Trầy góc', $assignment->return_description);
        Storage::disk('local')->assertExists($assignment->return_photo_path);
        $this->actingAs($this->hr)->get(route('asset-documents.photo', [$assignment->return_document_id, $assignment]))->assertOk();
        $this->actingAs($this->staff)->get(route('asset-documents.photo', [$assignment->return_document_id, $assignment]))->assertForbidden();
    }

    private function handoverPayload(int $employeeId, array $assetIds, array $o = []): array
    {
        return array_replace(['employee_id' => $employeeId, 'asset_ids' => $assetIds, 'issued_on' => '2026-11-10', 'condition_out' => 'Tốt', '_modal' => 'handover-asset'], $o);
    }

    private function returnPayload(int $employeeId, array $assignmentIds, array $o = []): array
    {
        return array_replace(['employee_id' => $employeeId, 'assignment_ids' => $assignmentIds, 'returned_on' => '2026-11-17', 'condition_in' => 'Tốt', 'status_after' => 'stock'], $o);
    }

    private function give(\App\Models\Employee $employee, Asset ...$assets): AssetHandoverDocument
    {
        return app(AssetHandoverService::class)->handover($this->hr, $employee, collect($assets)->pluck('id')->all(), ['issued_on' => '2026-11-10', 'condition_out' => 'Tốt']);
    }

    /** HR chỉ quản lý chi nhánh của mình (vai trò riêng, không có manage-hr-all-branches). */
    private function branchHr(): User
    {
        $role = Role::create(['name' => 'hr_branch', 'guard_name' => 'web']);
        $role->givePermissionTo(['view-assets', 'assign-assets', 'view-hr-team']);
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->grantHrAccess($user);
        $this->emp(['user_id' => $user->id]);

        return $user;
    }

    public function test_handover_creates_document_assignments_and_marks_asset_in_use(): void
    {
        $employee = $this->emp(['name' => 'Người nhận']);
        $a = $this->asset(['code' => 'LT-1']);
        $b = $this->asset(['code' => 'LT-2']);

        $this->actingAs($this->hr)->post(route('asset-handovers.store'), $this->handoverPayload($employee->id, [$a->id, $b->id], ['note' => 'Giao kèm túi']))
            ->assertRedirect(route('assets.index'))->assertSessionHasNoErrors()->assertSessionHas('asset_doc');

        $doc = AssetHandoverDocument::firstOrFail();
        $this->assertSame('BG-202611-0001', $doc->doc_no);
        $this->assertSame('handover', $doc->kind);
        $this->assertSame('Người nhận', $doc->employee_snapshot['name']);
        $this->assertSame(2, AssetAssignment::where('handover_document_id', $doc->id)->whereNull('returned_on')->count());
        $this->assertSame('in_use', $a->fresh()->status);
        $this->assertSame('in_use', $b->fresh()->status);
        $this->assertSame('Tốt', AssetAssignment::where('asset_id', $a->id)->value('condition_out'));
        $this->assertSame(1, Activity::where('description', 'asset_handover')->count());
    }

    public function test_handing_over_same_physical_asset_again_fails_and_creates_nothing_more(): void
    {
        $a = $this->asset();
        $first = $this->emp();
        $this->give($first, $a);

        $this->actingAs($this->hr)->post(route('asset-handovers.store'), $this->handoverPayload($this->emp()->id, [$a->id]))->assertSessionHasErrors('asset_ids');

        $this->assertSame(1, AssetHandoverDocument::count());
        $this->assertSame(1, AssetAssignment::count());
        $this->assertSame(1, Activity::where('description', 'asset_handover')->count());
    }

    public function test_handover_is_atomic_when_one_asset_is_invalid(): void
    {
        $good = $this->asset();
        $lost = $this->asset(['status' => 'lost']);

        $this->actingAs($this->hr)->post(route('asset-handovers.store'), $this->handoverPayload($this->emp()->id, [$good->id, $lost->id]))->assertSessionHasErrors('asset_ids');

        $this->assertSame(0, AssetHandoverDocument::count());
        $this->assertSame('stock', $good->fresh()->status);
    }

    public function test_digital_asset_respects_seat_limit_and_single_seat_per_employee(): void
    {
        $sw = $this->digital(['seats' => 2]);
        $e1 = $this->emp();
        $e2 = $this->emp();
        $e3 = $this->emp();

        $this->actingAs($this->hr)->post(route('asset-handovers.store'), $this->handoverPayload($e1->id, [$sw->id]))->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post(route('asset-handovers.store'), $this->handoverPayload($e1->id, [$sw->id]))->assertSessionHasErrors('asset_ids');
        $this->actingAs($this->hr)->post(route('asset-handovers.store'), $this->handoverPayload($e2->id, [$sw->id]))->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post(route('asset-handovers.store'), $this->handoverPayload($e3->id, [$sw->id]))->assertSessionHasErrors('asset_ids');

        $this->assertSame(2, AssetAssignment::where('asset_id', $sw->id)->whereNull('returned_on')->count());
        $this->assertSame(2, AssetHandoverDocument::count());
    }

    public function test_resigned_employee_cannot_receive_assets(): void
    {
        $gone = $this->emp(['is_active' => false, 'resigned_on' => '2026-10-01']);
        $a = $this->asset();

        $this->actingAs($this->hr)->post(route('asset-handovers.store'), $this->handoverPayload($gone->id, [$a->id]))->assertSessionHasErrors('employee_id');
        $this->assertSame(0, AssetAssignment::count());
    }

    public function test_handover_validation_rules(): void
    {
        $e = $this->emp();
        $a = $this->asset();

        $this->actingAs($this->hr)->post(route('asset-handovers.store'), $this->handoverPayload($e->id, []))->assertSessionHasErrors('asset_ids');
        $this->actingAs($this->hr)->post(route('asset-handovers.store'), $this->handoverPayload($e->id, [$a->id], ['issued_on' => '2026-12-31']))->assertSessionHasErrors('issued_on');
        $this->actingAs($this->hr)->post(route('asset-handovers.store'), $this->handoverPayload($e->id, [$a->id, 99999]))->assertSessionHasErrors('asset_ids');
        $this->assertSame(0, AssetHandoverDocument::count());
    }

    public function test_branch_limited_user_cannot_hand_over_asset_of_other_branch(): void
    {
        $user = $this->branchHr();
        $other = $this->asset(['branch_id' => $this->branchB->id]);
        $own = $this->asset();

        $this->actingAs($user)->post(route('asset-handovers.store'), $this->handoverPayload($this->emp()->id, [$other->id]))->assertSessionHasErrors('asset_ids');
        $this->actingAs($user)->post(route('asset-handovers.store'), $this->handoverPayload($this->emp()->id, [$own->id]))->assertSessionHasNoErrors();
        $this->assertSame(1, AssetAssignment::count());
    }

    public function test_branch_limited_user_cannot_hand_over_to_employee_of_other_branch(): void
    {
        $user = $this->branchHr();
        $foreign = $this->emp(['branch_id' => $this->branchB->id, 'team_id' => null]);
        $own = $this->asset();

        $this->actingAs($user)->post(route('asset-handovers.store'), $this->handoverPayload($foreign->id, [$own->id]))->assertForbidden();
        $this->assertSame(0, AssetAssignment::count());
    }

    public function test_user_without_assign_permission_gets_403(): void
    {
        $a = $this->asset();
        $e = $this->emp();
        $this->give($e, $a);
        $assignment = AssetAssignment::firstOrFail();

        $this->actingAs($this->manager)->post(route('asset-handovers.store'), $this->handoverPayload($e->id, [$a->id]))->assertForbidden();
        $this->actingAs($this->manager)->post(route('asset-returns.store'), $this->returnPayload($e->id, [$assignment->id]))->assertForbidden();
        $this->actingAs($this->staff)->post(route('asset-handovers.store'), [])->assertForbidden();
        $this->assertNull($assignment->fresh()->returned_on);
    }

    public function test_return_moves_asset_back_to_stock_and_writes_return_document(): void
    {
        $e = $this->emp();
        $a = $this->asset();
        $this->give($e, $a);
        $assignment = AssetAssignment::firstOrFail();

        $this->actingAs($this->hr)->post(route('asset-returns.store'), $this->returnPayload($e->id, [$assignment->id], ['condition_in' => 'Cũ']))
            ->assertRedirect(route('assets.index', ['tab' => 'holders']))->assertSessionHasNoErrors()->assertSessionHas('asset_doc');

        $assignment->refresh();
        $this->assertSame('2026-11-17', $assignment->returned_on->toDateString());
        $this->assertSame('Cũ', $assignment->condition_in);
        $this->assertSame('TH-202611-0001', $assignment->returnDocument->doc_no);
        $this->assertSame($this->hr->id, (int) $assignment->returned_by);
        $this->assertSame('stock', $a->fresh()->status);
        $this->assertSame(1, Activity::where('description', 'asset_return')->count());
    }

    public function test_return_can_send_asset_to_repair_or_mark_lost(): void
    {
        $e = $this->emp();
        $a = $this->asset();
        $b = $this->asset();
        $this->give($e, $a, $b);
        $ids = AssetAssignment::orderBy('id')->pluck('id', 'asset_id');

        $this->actingAs($this->hr)->post(route('asset-returns.store'), $this->returnPayload($e->id, [$ids[$a->id]], ['status_after' => 'repair']))->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post(route('asset-returns.store'), $this->returnPayload($e->id, [$ids[$b->id]], ['status_after' => 'lost']))->assertSessionHasNoErrors();

        $this->assertSame('repair', $a->fresh()->status);
        $this->assertSame('lost', $b->fresh()->status);
        $this->actingAs($this->hr)->post(route('asset-returns.store'), $this->returnPayload($e->id, [$ids[$a->id]], ['status_after' => 'disposed']))->assertSessionHasErrors('status_after');
    }

    public function test_returning_twice_only_applies_once(): void
    {
        $e = $this->emp();
        $a = $this->asset();
        $this->give($e, $a);
        $assignment = AssetAssignment::firstOrFail();

        $this->actingAs($this->hr)->post(route('asset-returns.store'), $this->returnPayload($e->id, [$assignment->id]))->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post(route('asset-returns.store'), $this->returnPayload($e->id, [$assignment->id], ['status_after' => 'repair']))->assertSessionHasErrors('assignment_ids');

        $this->assertSame(1, AssetHandoverDocument::where('kind', 'return')->count());
        $this->assertSame('stock', $a->fresh()->status);
        $this->assertSame(1, Activity::where('description', 'asset_return')->count());
    }

    public function test_return_for_wrong_employee_is_blocked(): void
    {
        $holder = $this->emp();
        $other = $this->emp();
        $a = $this->asset();
        $this->give($holder, $a);
        $assignment = AssetAssignment::firstOrFail();

        $this->actingAs($this->hr)->post(route('asset-returns.store'), $this->returnPayload($other->id, [$assignment->id]))->assertSessionHasErrors('assignment_ids');

        $this->assertNull($assignment->fresh()->returned_on);
        $this->assertSame('in_use', $a->fresh()->status);
    }

    public function test_return_date_cannot_precede_handover_date(): void
    {
        $e = $this->emp();
        $this->give($e, $this->asset());

        $this->actingAs($this->hr)->post(route('asset-returns.store'), $this->returnPayload($e->id, [AssetAssignment::firstOrFail()->id], ['returned_on' => '2026-11-01']))->assertSessionHasErrors('assignment_ids');
        $this->assertSame(0, AssetHandoverDocument::where('kind', 'return')->count());
    }

    public function test_digital_asset_stays_in_use_until_last_seat_is_returned(): void
    {
        $sw = $this->digital(['seats' => 2]);
        $e1 = $this->emp();
        $e2 = $this->emp();
        $this->give($e1, $sw);
        $this->give($e2, $sw);
        $first = AssetAssignment::where('employee_id', $e1->id)->firstOrFail();
        $second = AssetAssignment::where('employee_id', $e2->id)->firstOrFail();

        $this->actingAs($this->hr)->post(route('asset-returns.store'), $this->returnPayload($e1->id, [$first->id]))->assertSessionHasNoErrors();
        $this->assertSame('in_use', $sw->fresh()->status);
        $this->actingAs($this->hr)->post(route('asset-returns.store'), $this->returnPayload($e2->id, [$second->id]))->assertSessionHasNoErrors();
        $this->assertSame('stock', $sw->fresh()->status);
    }

    public function test_resigned_employee_can_still_return_assets(): void
    {
        $e = $this->emp();
        $this->give($e, $this->asset());
        $e->update(['is_active' => false]);

        $this->actingAs($this->hr)->post(route('asset-returns.store'), $this->returnPayload($e->id, [AssetAssignment::firstOrFail()->id]))->assertSessionHasNoErrors();
        $this->assertNotNull(AssetAssignment::firstOrFail()->returned_on);
    }

    public function test_document_numbers_increase_per_kind_and_reset_each_month(): void
    {
        $e = $this->emp();
        $a = $this->asset();
        $b = $this->asset();

        $one = $this->give($e, $a);
        $two = $this->give($e, $b);
        $this->assertSame(['BG-202611-0001', 'BG-202611-0002'], [$one->doc_no, $two->doc_no]);

        $return = app(AssetHandoverService::class)->return($this->hr, $e, [AssetAssignment::where('asset_id', $a->id)->value('id')], ['returned_on' => '2026-11-17', 'condition_in' => 'Tốt', 'status_after' => 'stock']);
        $this->assertSame('TH-202611-0001', $return->doc_no);

        Carbon::setTestNow('2026-12-02 09:00:00');
        $three = app(AssetHandoverService::class)->handover($this->hr, $e, [$a->id], ['issued_on' => '2026-12-02', 'condition_out' => 'Tốt']);
        $this->assertSame('BG-202612-0001', $three->doc_no);
    }

    public function test_doc_no_is_unique_at_database_level(): void
    {
        $e = $this->emp();
        $doc = $this->give($e, $this->asset());

        $this->expectException(\Illuminate\Database\QueryException::class);
        AssetHandoverDocument::create(['doc_no' => $doc->doc_no, 'kind' => 'handover', 'employee_id' => $e->id, 'branch_id' => $this->branchA->id, 'issued_on' => '2026-11-10']);
    }

    public function test_resign_warns_when_employee_still_holds_assets(): void
    {
        $e = $this->emp();
        $this->give($e, $this->asset(), $this->asset());

        $response = $this->actingAs($this->admin)->post(route('hr-profiles.resign', $e), ['reason' => 'Nghỉ việc'])->assertRedirect(route('employees.index'));

        $response->assertSessionHas('warning', 'Đang giữ 2 tài sản — cần lập phiếu thu hồi.');
        $response->assertSessionHas('asset_recall_url');
        $this->assertFalse($e->fresh()->is_active);
        $this->assertSame(2, AssetAssignment::whereNull('returned_on')->count());
    }

    public function test_resign_without_assets_has_no_warning(): void
    {
        $e = $this->emp();

        $this->actingAs($this->admin)->post(route('hr-profiles.resign', $e), ['reason' => 'Nghỉ việc'])->assertSessionMissing('warning');
    }
}
