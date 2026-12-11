<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Services\Hr\Assets\AssetHandoverService;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Activitylog\Models\Activity;

class AssetsTest extends AssetTestCase
{
    /** @return array<int, array{0: string, 1: string}> */
    private function protectedRoutes(): array
    {
        $asset = $this->asset();
        $doc = app(AssetHandoverService::class);
        $e = $this->emp();
        $held = $this->asset();
        $document = $doc->handover($this->admin, $e, [$held->id], ["issued_on" => "2026-11-10", "condition_out" => "Tốt"]);

        return [
            ['get', route('assets.index')], ['get', route('assets.export')], ['get', route('assets.import-template')], ['post', route('assets.import')],
            ['post', route('assets.store')], ['get', route('assets.show', $asset)], ['put', route('assets.update', $asset)], ['post', route('assets.renew', $asset)],
            ['delete', route('assets.destroy', $asset)], ['post', route('asset-categories.store')], ['put', route('asset-categories.update', $this->laptops)],
            ['delete', route('asset-categories.destroy', $this->laptops)], ['post', route('asset-handovers.store')], ['post', route('asset-returns.store')],
            ['get', route('asset-documents.print', $document)],
        ];
    }

    public function test_guest_is_redirected_to_login_on_every_route(): void
    {
        foreach ($this->protectedRoutes() as [$method, $url]) {
            $this->{$method}($url)->assertRedirect(route('login'));
        }
    }

    public function test_user_without_permission_gets_403_on_every_route(): void
    {
        foreach ($this->protectedRoutes() as [$method, $url]) {
            $this->actingAs($this->staff)->{$method}($url)->assertForbidden();
        }
    }

    public function test_manager_with_view_only_cannot_write_or_export(): void
    {
        $asset = $this->asset();
        $this->actingAs($this->manager)->get(route('assets.index'))->assertOk();
        $this->actingAs($this->manager)->get(route('assets.export'))->assertForbidden();
        $this->actingAs($this->manager)->post(route('assets.store'), $this->formData())->assertForbidden();
        $this->actingAs($this->manager)->put(route('assets.update', $asset), $this->formData())->assertForbidden();
        $this->actingAs($this->manager)->delete(route('assets.destroy', $asset))->assertForbidden();
        $this->actingAs($this->manager)->post(route('asset-handovers.store'), [])->assertForbidden();
        $this->assertNotNull(Asset::find($asset->id));
    }

    public function test_hr_creates_asset_and_activity_is_logged(): void
    {
        $this->actingAs($this->hr)->post(route('assets.store'), $this->formData(['_modal' => 'create-asset']))
            ->assertRedirect(route('assets.index', ['tab' => 'list']))->assertSessionHasNoErrors();

        $asset = Asset::where('code', 'NEW-1')->firstOrFail();
        $this->assertSame('physical', $asset->type);
        $this->assertSame('24000000.00', $asset->original_value);
        $this->assertSame($this->hr->id, (int) $asset->created_by);
        $this->assertSame(1, Activity::where('description', 'created_asset')->count());
    }

    public function test_create_digital_requires_plan_and_ignores_digital_fields_for_physical(): void
    {
        $this->actingAs($this->hr)->post(route('assets.store'), $this->formData(['code' => 'SW-1', 'asset_category_id' => $this->software->id]))
            ->assertSessionHasErrors(['plan_name', 'seats']);

        $this->actingAs($this->hr)->post(route('assets.store'), $this->formData(['code' => 'LT-1', 'plan_name' => 'Pro', 'seats' => 9, 'account_ref' => 'a@b.c']))->assertSessionHasNoErrors();
        $physical = Asset::where('code', 'LT-1')->first();
        $this->assertNull($physical->plan_name);
        $this->assertSame(1, (int) $physical->seats);
        $this->assertNull($physical->account_ref);

        $this->actingAs($this->hr)->post(route('assets.store'), $this->formData(['code' => 'SW-2', 'asset_category_id' => $this->software->id, 'plan_name' => 'Team', 'seats' => 5, 'renewal_date' => '2026-12-01', 'renewal_cycle_months' => 12]))->assertSessionHasNoErrors();
        $this->assertSame('digital', Asset::where('code', 'SW-2')->value('type'));
    }

    public function test_submitted_type_must_match_category_type(): void
    {
        $this->actingAs($this->hr)->post(route('assets.store'), $this->formData(['code' => 'MIS-1', 'type' => 'digital']))->assertSessionHasErrors('type');
        $this->assertSame(0, Asset::where('code', 'MIS-1')->count());
    }

    public function test_duplicate_code_is_rejected_even_for_soft_deleted_asset(): void
    {
        $old = $this->asset(['code' => 'DUP-1']);
        $old->delete();

        $this->actingAs($this->hr)->post(route('assets.store'), $this->formData(['code' => 'DUP-1']))->assertSessionHasErrors('code');
        $this->assertSame(0, Asset::where('code', 'DUP-1')->count());
        $this->assertSame(1, Asset::withTrashed()->where('code', 'DUP-1')->count());
    }

    public function test_category_for_other_branch_is_rejected(): void
    {
        $only = AssetCategory::create(['name' => 'Chỉ chi nhánh B', 'type' => 'physical', 'branch_id' => $this->branchB->id, 'is_active' => true]);

        $this->actingAs($this->hr)->post(route('assets.store'), $this->formData(['code' => 'CAT-1', 'asset_category_id' => $only->id]))->assertSessionHasErrors('asset_category_id');
    }

    public function test_update_changes_asset_and_logs(): void
    {
        $asset = $this->asset(['code' => 'UP-1']);

        $this->actingAs($this->hr)->put(route('assets.update', $asset), $this->formData(['code' => 'UP-1', 'name' => 'Tên mới', 'status' => 'repair', '_modal' => 'edit-asset']))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Tên mới', $asset->fresh()->name);
        $this->assertSame('repair', $asset->fresh()->status);
        $this->assertSame(1, Activity::where('description', 'updated_asset')->count());
    }

    public function test_status_in_use_only_comes_from_handover_and_assigned_asset_cannot_change_status(): void
    {
        $asset = $this->asset(['code' => 'ST-1']);
        $this->actingAs($this->hr)->put(route('assets.update', $asset), $this->formData(['code' => 'ST-1', 'status' => 'in_use']))->assertSessionHasErrors('status');

        app(AssetHandoverService::class)->handover($this->hr, $this->emp(), [$asset->id], ['issued_on' => '2026-11-10', 'condition_out' => 'Tốt']);
        $this->actingAs($this->hr)->put(route('assets.update', $asset), $this->formData(['code' => 'ST-1', 'status' => 'stock']))->assertSessionHasErrors('status');
        $this->assertSame('in_use', $asset->fresh()->status);
    }

    public function test_cannot_delete_asset_with_open_assignment(): void
    {
        $asset = $this->asset();
        app(AssetHandoverService::class)->handover($this->hr, $this->emp(), [$asset->id], ['issued_on' => '2026-11-10', 'condition_out' => 'Tốt']);

        $this->actingAs($this->hr)->delete(route('assets.destroy', $asset))->assertRedirect(route('assets.index'))->assertSessionHas('error');

        $this->assertNotNull(Asset::find($asset->id));
        $this->assertSame(0, Activity::where('description', 'deleted_asset')->count());
    }

    public function test_delete_free_asset_soft_deletes_and_logs(): void
    {
        $asset = $this->asset();

        $this->actingAs($this->hr)->delete(route('assets.destroy', $asset))->assertRedirect(route('assets.index'))->assertSessionHas('success');

        $this->assertSoftDeleted('assets', ['id' => $asset->id]);
        $this->assertSame(1, Activity::where('description', 'deleted_asset')->count());
    }

    public function test_manager_only_sees_assets_of_own_branch(): void
    {
        $this->asset(['name' => 'Máy chi nhánh A']);
        $other = $this->asset(['name' => 'Máy chi nhánh B', 'branch_id' => $this->branchB->id]);

        $this->actingAs($this->manager)->get(route('assets.index'))->assertOk()->assertSee('Máy chi nhánh A')->assertDontSee('Máy chi nhánh B');
        $this->actingAs($this->manager)->get(route('assets.show', $other))->assertForbidden();
        $this->actingAs($this->hr)->get(route('assets.index'))->assertSee('Máy chi nhánh B');
    }

    public function test_index_filters_and_hides_columns(): void
    {
        $this->asset(['name' => 'Laptop Dell', 'serial_no' => 'SN-777']);
        $this->asset(['name' => 'Chuột Logitech']);

        $found = $this->actingAs($this->hr)->get(route('assets.index', ['search' => 'SN-777']))->assertOk()->viewData('assets');
        $this->assertSame(['Laptop Dell'], $found->pluck('name')->all());
        $this->actingAs($this->hr)->get(route('assets.index', ['cols' => ['serial_no']]))->assertOk()->assertSee('Số serial', false)->assertSee('<span>Serial</span>', false)->assertDontSee('<span>Chi nhánh</span>', false);
    }

    public function test_renew_adds_one_cycle_and_logs(): void
    {
        $asset = $this->digital(['renewal_date' => '2026-12-01', 'renewal_cycle_months' => 12]);

        $this->actingAs($this->hr)->post(route('assets.renew', $asset), ['renewal_cost' => '1.200.000'])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('2027-12-01', $asset->fresh()->renewal_date->toDateString());
        $this->assertSame(1, Activity::where('description', 'renewed_asset')->count());
    }

    public function test_renew_rejects_physical_or_missing_cycle(): void
    {
        $physical = $this->asset();
        $noCycle = $this->digital(['renewal_date' => '2026-12-01']);

        $this->actingAs($this->hr)->post(route('assets.renew', $physical))->assertSessionHasErrors('renewal');
        $this->actingAs($this->hr)->post(route('assets.renew', $noCycle))->assertSessionHasErrors('renewal');
        $this->assertSame('2026-12-01', $noCycle->fresh()->renewal_date->toDateString());
    }

    public function test_export_downloads_xlsx(): void
    {
        $this->asset(['name' => 'Máy xuất file']);
        Excel::fake();

        $this->actingAs($this->hr)->get(route('assets.export'))->assertOk();

        Excel::assertDownloaded('tai-san.xlsx', fn ($export) => $export->collection()->count() === 1 && $export->collection()->first()[1] === 'Máy xuất file');
        $this->assertSame(1, Activity::where('description', 'exported_assets')->count());
        $this->actingAs($this->manager)->get(route('assets.export'))->assertForbidden();
    }

    public function test_import_template_downloads_csv(): void
    {
        $this->actingAs($this->hr)->get(route('assets.import-template'))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    private function csv(array $rows): UploadedFile
    {
        $head = 'code,name,category,branch_code,purchase_date,original_value,useful_life_months,status,plan_name,seats,renewal_date,renewal_cycle_months';
        $lines = array_map(fn ($r) => implode(',', $r), $rows);

        return UploadedFile::fake()->createWithContent('assets.csv', $head."\n".implode("\n", $lines)."\n");
    }

    public function test_import_reports_each_bad_row_and_saves_nothing(): void
    {
        $file = $this->csv([
            ['IMP-1', 'Máy tốt', 'Máy tính', 'BRA', '2026-01-01', '10000000', '36', 'stock', '', '', '', ''],
            ['IMP-2', 'Nhóm sai', 'Không có nhóm', 'BRA', '', '0', '', '', '', '', '', ''],
            ['IMP-1', 'Trùng mã trong file', 'Máy tính', 'BRA', '', '0', '', '', '', '', '', ''],
            ['IMP-3', 'Sai chi nhánh', 'Máy tính', 'XXX', '', '0', '', '', '', '', '', ''],
        ]);

        $this->actingAs($this->hr)->post(route("assets.import"), ["file" => $file])->assertSessionHasErrors("file");

        $messages = implode(' | ', session('errors')->get('file'));
        $this->assertStringContainsString('Dòng 3', $messages);
        $this->assertStringContainsString('Dòng 4', $messages);
        $this->assertStringContainsString('Dòng 5', $messages);
        $this->assertStringNotContainsString('Dòng 2', $messages);
        $this->assertSame(0, Asset::count());
    }

    public function test_import_creates_assets_with_category_defaults(): void
    {
        $file = $this->csv([
            ['IMP-10', 'Laptop A', 'Máy tính', 'BRA', '2026-01-01', '10000000', '', 'stock', '', '', '', ''],
            ['IMP-11', 'Figma', 'Phần mềm', 'BRA', '', '0', '', '', 'Org', '3', '2026-12-20', '12'],
        ]);

        $this->actingAs($this->hr)->post(route('assets.import'), ['file' => $file])->assertSessionHasNoErrors()->assertRedirect(route('assets.index'));

        $this->assertSame(2, Asset::count());
        $this->assertSame(36, (int) Asset::where('code', 'IMP-10')->value('useful_life_months'));
        $this->assertSame('digital', Asset::where('code', 'IMP-11')->value('type'));
        $this->assertSame(1, Activity::where('description', 'imported_assets')->count());
    }

    public function test_import_rejects_branch_outside_scope(): void
    {
        // Vai trò hr mặc định có manage-hr-all-branches; dùng vai trò riêng để mô phỏng HR chỉ quản lý 1 chi nhánh.
        $limited = \Spatie\Permission\Models\Role::create(['name' => 'hr_limited', 'guard_name' => 'web']);
        $limited->givePermissionTo(['create-assets', 'view-assets', 'view-hr-team']);
        $user = \App\Models\User::factory()->create();
        $user->assignRole($limited);
        $this->grantHrAccess($user);
        $this->emp(['user_id' => $user->id]);

        $file = $this->csv([['IMP-20', 'Ngoài phạm vi', 'Máy tính', 'BRB', '', '0', '', '', '', '', '', '']]);
        $this->actingAs($user)->post(route('assets.import'), ['file' => $file])->assertSessionHasErrors('file');
        $this->assertSame(0, Asset::count());

        $ok = $this->csv([['IMP-21', 'Trong phạm vi', 'Máy tính', '', '', '0', '', '', '', '', '', '']]);
        $this->actingAs($user)->post(route('assets.import'), ['file' => $ok])->assertSessionHasNoErrors();
        $this->assertSame($this->branchA->id, (int) Asset::where('code', 'IMP-21')->value('branch_id'));
    }

    public function test_category_crud_and_delete_blocked_when_it_has_assets(): void
    {
        $this->actingAs($this->hr)->post(route('asset-categories.store'), ['name' => 'Màn hình', 'type' => 'physical', 'default_useful_life_months' => 48, 'is_active' => 1])
            ->assertRedirect(route('assets.index', ['tab' => 'categories']))->assertSessionHasNoErrors();
        $category = AssetCategory::where('name', 'Màn hình')->firstOrFail();

        $this->actingAs($this->hr)->put(route('asset-categories.update', $category), ['name' => 'Màn hình LCD', 'type' => 'physical', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Màn hình LCD', $category->fresh()->name);

        $this->asset(['asset_category_id' => $category->id]);
        $this->actingAs($this->hr)->delete(route('asset-categories.destroy', $category))->assertSessionHas('error');
        $this->actingAs($this->hr)->put(route('asset-categories.update', $category), ['name' => 'X', 'type' => 'digital'])->assertSessionHasErrors('type');
        $this->assertNotNull(AssetCategory::find($category->id));

        $empty = AssetCategory::create(['name' => 'Rỗng', 'type' => 'physical', 'is_active' => true]);
        $this->actingAs($this->hr)->delete(route('asset-categories.destroy', $empty))->assertSessionHas('success');
        $this->assertSoftDeleted('asset_categories', ['id' => $empty->id]);
        $this->assertSame(3, Activity::whereIn('description', ['created_asset_category', 'updated_asset_category', 'deleted_asset_category'])->count());
    }

    public function test_show_page_lists_history(): void
    {
        $asset = $this->asset(['name' => 'Máy có lịch sử']);
        $employee = $this->emp(['name' => 'Người từng giữ']);
        app(AssetHandoverService::class)->handover($this->hr, $employee, [$asset->id], ['issued_on' => '2026-11-10', 'condition_out' => 'Tốt']);

        $this->actingAs($this->hr)->get(route('assets.show', $asset))->assertOk()->assertSee('Máy có lịch sử')->assertSee('Người từng giữ')->assertSee('BG-202611-0001');
    }

    public function test_index_renders_every_tab_for_hr(): void
    {
        $asset = $this->asset();
        app(AssetHandoverService::class)->handover($this->hr, $this->emp(['name' => 'Người giữ máy']), [$asset->id], ['issued_on' => '2026-11-10', 'condition_out' => 'Tốt']);

        foreach (['list', 'holders', 'categories', 'documents'] as $tab) {
            $this->actingAs($this->hr)->get(route('assets.index', ['tab' => $tab]))->assertOk();
        }
        $this->actingAs($this->hr)->get(route('assets.index', ['tab' => 'holders']))->assertSee('Người giữ máy')->assertSee('Thu hồi');
    }
}
