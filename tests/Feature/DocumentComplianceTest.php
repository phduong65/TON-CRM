<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeDocumentType;
use App\Models\EmployeeDocumentWaiver;
use App\Models\EmployeeFile;
use App\Models\User;
use Database\Seeders\DocumentCompliancePermissionsSeeder;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class DocumentComplianceTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    private User $manager;

    private User $staff;

    private Branch $branchA;

    private Branch $branchB;

    private Employee $empA;

    private Employee $empB;

    private EmployeeDocumentType $cccd;

    private EmployeeDocumentType $health;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->seed(HrFoundationPermissionsSeeder::class);
        $this->seed(DocumentCompliancePermissionsSeeder::class);

        EmployeeDocumentType::query()->forceDelete();
        $this->branchA = Branch::create(['name' => 'Branch A', 'code' => 'DMA', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'Branch B', 'code' => 'DMB', 'is_active' => true]);
        $this->hr = User::factory()->create();
        $this->hr->assignRole('hr');
        $this->manager = User::factory()->create();
        $this->manager->assignRole('manager');
        $this->grantHrAccess($this->manager);
        Employee::create(['user_id' => $this->manager->id, 'branch_id' => $this->branchA->id, 'code' => 'DM-M', 'name' => 'Manager A', 'is_active' => true]);
        $this->staff = User::factory()->create();
        $this->staff->assignRole('staff');
        Employee::create(['user_id' => $this->staff->id, 'branch_id' => $this->branchA->id, 'code' => 'DM-S', 'name' => 'Staff A', 'is_active' => true]);
        $this->empA = Employee::create(['branch_id' => $this->branchA->id, 'code' => 'DM-A', 'name' => 'Person In A', 'is_active' => true]);
        $this->empB = Employee::create(['branch_id' => $this->branchB->id, 'code' => 'DM-B', 'name' => 'Person In B', 'is_active' => true]);
        $this->cccd = EmployeeDocumentType::create(['code' => 'CCCD', 'name' => 'Bản sao CCCD', 'is_required' => true, 'sort_order' => 1]);
        $this->health = EmployeeDocumentType::create(['code' => 'KHAMSK', 'name' => 'Giấy khám sức khỏe', 'is_required' => true, 'has_expiry' => true, 'sort_order' => 2]);
    }

    private function typePayload(array $over = []): array
    {
        return $over + ['code' => 'NEW1', 'name' => 'Loại mới', 'is_required' => 1, 'has_expiry' => 0, 'is_active' => 1, 'sort_order' => 5];
    }

    public function test_guest_redirects_and_staff_gets_403(): void
    {
        $this->get(route('hr-document-matrix.index'))->assertRedirect(route('login'));
        $this->actingAs($this->staff)->get(route('hr-document-matrix.index'))->assertForbidden();
    }

    public function test_hr_sees_matrix_and_manager_only_own_branch(): void
    {
        $this->actingAs($this->hr)->get(route('hr-document-matrix.index'))->assertOk()
            ->assertSee('Person In A')->assertSee('Person In B')->assertSee('Bản sao CCCD');
        $this->actingAs($this->manager)->get(route('hr-document-matrix.index'))->assertOk()
            ->assertSee('Person In A')->assertDontSee('Person In B');
    }

    public function test_matrix_never_leaks_download_link_to_user_without_sensitive_access(): void
    {
        $file = EmployeeFile::create(['employee_id' => $this->empA->id, 'document_type_id' => $this->cccd->id, 'label' => 'F', 'file_name' => 'f.pdf', 'file_path' => 'x/f.pdf']);
        $html = $this->actingAs($this->manager)->get(route('hr-document-matrix.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('hr-files/'.$file->id.'/download', $html);
        $this->assertStringNotContainsString('f.pdf', $html);
        $this->assertStringNotContainsString('employees/'.$this->empA->id.'?tab=files', $html);
        $person = $this->actingAs($this->manager)->get(route('hr-document-matrix.index', ['tab' => 'person', 'employee_id' => $this->empA->id]))->assertOk()->getContent();
        $this->assertStringNotContainsString('hr-files/'.$file->id.'/download', $person);
        $this->actingAs($this->hr)->get(route('hr-document-matrix.index', ['tab' => 'person', 'employee_id' => $this->empA->id]))
            ->assertOk()->assertSee('hr-files/'.$file->id.'/download', false);
    }

    public function test_matrix_links_to_latest_valid_file_only_for_authorized_users(): void
    {
        $valid = EmployeeFile::create(['employee_id' => $this->empA->id, 'document_type_id' => $this->cccd->id, 'label' => 'Hợp lệ', 'file_name' => 'valid.pdf', 'file_path' => 'x/valid.pdf']);
        $expired = EmployeeFile::create(['employee_id' => $this->empA->id, 'document_type_id' => $this->cccd->id, 'label' => 'Hết hạn', 'file_name' => 'expired.pdf', 'file_path' => 'x/expired.pdf', 'expires_on' => now()->subDay()->toDateString()]);

        $this->actingAs($this->hr)->get(route('hr-document-matrix.index'))->assertOk()
            ->assertSee(route('hr-files.download', $valid), false)
            ->assertSee('Tệp: valid.pdf', false)
            ->assertSee('Cập nhật: '.$valid->updated_at->format('d/m/Y H:i'), false)
            ->assertDontSee('Tệp: expired.pdf', false)
            ->assertDontSee(route('hr-files.download', $expired), false);
        $this->actingAs($this->manager)->get(route('hr-document-matrix.index'))->assertOk()
            ->assertDontSee(route('hr-files.download', $valid), false);
    }

    public function test_person_tab_out_of_scope_employee_is_403(): void
    {
        $this->actingAs($this->manager)->get(route('hr-document-matrix.index', ['tab' => 'person', 'employee_id' => $this->empB->id]))->assertForbidden();
    }

    public function test_only_missing_filter_hides_complete_people(): void
    {
        $this->health->update(['is_required' => false]);
        EmployeeFile::create(['employee_id' => $this->empA->id, 'document_type_id' => $this->cccd->id, 'label' => 'F', 'file_name' => 'f.pdf', 'file_path' => 'x/f.pdf']);

        $this->actingAs($this->hr)->get(route('hr-document-matrix.index', ['only_missing' => 1]))->assertOk()
            ->assertDontSee('Person In A')->assertSee('Person In B');
    }

    public function test_type_crud_with_permission_and_activity(): void
    {
        $this->actingAs($this->hr)->post(route('hr-document-types.store'), $this->typePayload(['applies_to' => ['employment_types' => ['intern'], 'is_office' => '1']]))->assertRedirect();
        $type = EmployeeDocumentType::where('code', 'NEW1')->firstOrFail();
        $this->assertSame(['employment_types' => ['intern'], 'is_office' => true, 'position_ids' => []], $type->applies_to);
        $this->assertNotNull(Activity::where('description', 'created_document_type')->first());

        $this->actingAs($this->hr)->put(route('hr-document-types.update', $type), $this->typePayload(['name' => 'Đổi tên']))->assertRedirect();
        $this->assertSame('Đổi tên', $type->fresh()->name);

        $this->actingAs($this->hr)->delete(route('hr-document-types.destroy', $type))->assertRedirect();
        $this->assertSoftDeleted($type);

        // tạo lại cùng mã: khôi phục bản đã xoá mềm, không lỗi 500
        $this->actingAs($this->hr)->post(route('hr-document-types.store'), $this->typePayload())->assertRedirect();
        $this->assertSame(1, EmployeeDocumentType::withTrashed()->where('code', 'NEW1')->count());
        $this->assertNull($type->fresh()->deleted_at);
    }

    public function test_type_crud_without_permission_is_403(): void
    {
        $this->actingAs($this->manager)->post(route('hr-document-types.store'), $this->typePayload())->assertForbidden();
        $this->actingAs($this->manager)->put(route('hr-document-types.update', $this->cccd), $this->typePayload())->assertForbidden();
        $this->actingAs($this->manager)->delete(route('hr-document-types.destroy', $this->cccd))->assertForbidden();
        $this->actingAs($this->staff)->post(route('hr-document-types.store'), $this->typePayload())->assertForbidden();
        $this->assertDatabaseMissing('employee_document_types', ['code' => 'NEW1']);
    }

    public function test_type_validation_rejects_duplicate_code_and_bad_employment_type(): void
    {
        $this->actingAs($this->hr)->post(route('hr-document-types.store'), $this->typePayload(['code' => 'CCCD']))->assertSessionHasErrors('code');
        $this->actingAs($this->hr)->post(route('hr-document-types.store'), $this->typePayload(['applies_to' => ['employment_types' => ['bogus']]]))
            ->assertSessionHasErrors('applies_to.employment_types.0');
    }

    public function test_waiver_created_twice_yields_one_record(): void
    {
        $payload = ['employee_id' => $this->empA->id, 'document_type_id' => $this->cccd->id, 'reason' => 'Người nước ngoài'];
        $this->actingAs($this->hr)->post(route('hr-document-waivers.store'), $payload)->assertRedirect();
        $this->actingAs($this->hr)->post(route('hr-document-waivers.store'), $payload)->assertRedirect();

        $this->assertSame(1, EmployeeDocumentWaiver::count());
        $this->assertSame(1, Activity::where('description', 'created_document_waiver')->count());
    }

    public function test_waiver_requires_reason_and_scope_and_permission(): void
    {
        $payload = ['employee_id' => $this->empB->id, 'document_type_id' => $this->cccd->id, 'reason' => 'x'];
        $this->actingAs($this->hr)->post(route('hr-document-waivers.store'), ['reason' => ''] + $payload)->assertSessionHasErrors('reason');

        $this->manager->givePermissionTo('edit-hr-profiles');
        $this->actingAs($this->manager)->post(route('hr-document-waivers.store'), $payload)->assertForbidden();
        $this->actingAs($this->staff)->post(route('hr-document-waivers.store'), ['employee_id' => $this->empA->id] + $payload)->assertForbidden();
        $this->assertSame(0, EmployeeDocumentWaiver::count());
    }

    public function test_waiver_can_be_removed_but_not_out_of_scope(): void
    {
        $mine = EmployeeDocumentWaiver::create(['employee_id' => $this->empA->id, 'document_type_id' => $this->cccd->id, 'reason' => 'x']);
        $other = EmployeeDocumentWaiver::create(['employee_id' => $this->empB->id, 'document_type_id' => $this->cccd->id, 'reason' => 'x']);
        $this->manager->givePermissionTo('edit-hr-profiles');

        $this->actingAs($this->manager)->delete(route('hr-document-waivers.destroy', $other))->assertForbidden();
        $this->actingAs($this->manager)->delete(route('hr-document-waivers.destroy', $mine))->assertRedirect();
        $this->assertSame(1, EmployeeDocumentWaiver::count());
    }

    public function test_upload_stores_document_type_and_expiry(): void
    {
        Storage::fake('local');
        $this->actingAs($this->hr)->post(route('hr-files.store', $this->empA), [
            'label' => 'CCCD', 'document_type_id' => $this->cccd->id, 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
        ])->assertRedirect();

        $file = EmployeeFile::firstOrFail();
        $this->assertSame($this->cccd->id, $file->document_type_id);
        $this->assertNull($file->expires_on);
    }

    public function test_upload_requires_expiry_for_expiring_type(): void
    {
        Storage::fake('local');
        $payload = ['label' => 'KSK', 'document_type_id' => $this->health->id, 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')];

        $this->actingAs($this->hr)->postJson(route('hr-files.store', $this->empA), $payload)->assertStatus(422)->assertJsonValidationErrors('expires_on');
        $this->assertSame(0, EmployeeFile::count());

        $payload['file'] = UploadedFile::fake()->create('a.pdf', 10, 'application/pdf');
        $this->actingAs($this->hr)->post(route('hr-files.store', $this->empA), $payload + ['expires_on' => now()->addYear()->toDateString()])->assertRedirect();
        $this->assertSame(1, EmployeeFile::count());
        $this->assertNotNull(EmployeeFile::first()->expires_on);
    }

    public function test_employee_files_tab_shows_checklist(): void
    {
        $this->actingAs($this->hr)->get(route('employees.show', ['employee' => $this->empA, 'tab' => 'files']))
            ->assertOk()->assertSee('Checklist giấy tờ')->assertSee('Bản sao CCCD');
    }
}
