<?php

namespace Tests\Feature;

use App\Jobs\SendHrPush;
use App\Models\Announcement;
use App\Models\Branch;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\EmployeeFile;
use App\Models\EmployeeProfile;
use App\Models\Notification;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\Team;
use App\Models\User;
use App\Services\Hr\HrPublicationService;
use App\Services\Hr\HrReminderService;
use App\Services\PushNotificationService;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class HrFoundationTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    private User $manager;

    private User $staff;

    private Employee $employee;

    private Employee $outsider;

    private Branch $branch;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Storage::fake('local');
        $this->seed(HrFoundationPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'Branch A', 'code' => 'HRA', 'is_active' => true]);
        $other = Branch::create(['name' => 'Branch B', 'code' => 'HRB', 'is_active' => true]);
        $this->team = Team::create(['branch_id' => $this->branch->id, 'name' => 'Service', 'code' => 'HRS', 'is_active' => true]);
        $this->hr = User::factory()->create();
        $this->hr->assignRole('hr');
        $this->manager = User::factory()->create();
        $this->manager->assignRole('manager');
        $this->grantHrAccess($this->manager);
        Employee::create(['user_id' => $this->manager->id, 'branch_id' => $this->branch->id, 'team_id' => $this->team->id, 'code' => 'HR-M', 'name' => 'Manager A', 'is_active' => true]);
        $this->staff = User::factory()->create();
        $this->staff->assignRole('staff');
        $this->employee = Employee::create(['user_id' => $this->staff->id, 'branch_id' => $this->branch->id, 'team_id' => $this->team->id, 'code' => 'HR-A', 'name' => 'Employee A', 'is_active' => true]);
        $this->outsider = Employee::create(['branch_id' => $other->id, 'code' => 'HR-B', 'name' => 'Private B', 'is_active' => true]);
    }

    private function documentData(array $overrides = []): array
    {
        return array_replace(['code' => 'SOP-01', 'title' => 'SOP Service', 'content' => 'Nội dung bản một',
            'target' => 'team', 'target_ids' => [$this->team->id], 'requires_acknowledgement' => '1',
            'effective_from' => today()->toDateString(), 'due_on' => today()->addDays(7)->toDateString()], $overrides);
    }

    private function announcementData(array $overrides = []): array
    {
        return array_replace(['title' => 'Lịch lễ', 'body' => 'Thông báo cho đội Service',
            'target' => 'team', 'target_ids' => [$this->team->id], 'requires_acknowledgement' => '1'], $overrides);
    }

    private function publishDocument(): DocumentVersion
    {
        $this->actingAs($this->hr)->post(route('hr-documents.store'), $this->documentData())->assertSessionHasNoErrors()->assertRedirect();
        $version = Document::firstOrFail()->versions()->firstOrFail();
        $this->post(route('hr-documents.publish', $version))->assertRedirect();

        return $version->refresh();
    }

    public function test_all_hr_indexes_and_detail_pages_render(): void
    {
        foreach (['employees.index', 'hr-contracts.index', 'hr-documents.index', 'hr-announcements.index'] as $route) {
            $this->actingAs($this->hr)->get(route($route))->assertOk();
        }
        $this->get(route('employees.show', $this->employee))->assertOk()->assertSee('Employee A');
        $version = $this->publishDocument();
        $this->get(route('hr-documents.index'))->assertOk()->assertSee('SOP Service');
        $this->get(route('hr-documents.show', $version))->assertOk();
        $this->post(route('hr-announcements.store'), $this->announcementData())->assertRedirect();
        $announcement = Announcement::firstOrFail();
        $this->get(route('hr-announcements.index'))->assertOk();
        $this->get(route('hr-announcements.show', $announcement))->assertOk();
    }

    public function test_guest_and_user_without_permission_cannot_access_hr_modules(): void
    {
        $this->get(route('hr-documents.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('hr-documents.index'))->assertForbidden();
        $this->actingAs($this->staff)->post(route('hr-documents.store'), $this->documentData())->assertForbidden();
        $this->actingAs($this->staff)->post(route('hr-announcements.store'), $this->announcementData())->assertForbidden();
    }

    public function test_hr_profiles_are_scoped_and_sensitive_fields_are_encrypted_and_not_leaked(): void
    {
        EmployeeProfile::create(['employee_id' => $this->employee->id, 'identity_number' => 'SECRET-12345']);
        $profile = EmployeeProfile::firstOrFail();
        $this->assertNotSame('SECRET-12345', $profile->getRawOriginal('identity_number'));
        $this->assertArrayNotHasKey('identity_number', $profile->toArray());
        $this->actingAs($this->manager)->get(route('employees.show', $this->employee))->assertOk()->assertDontSee('SECRET-12345');
        $this->get(route('employees.show', $this->outsider))->assertForbidden();
        $this->get(route('employees.index'))->assertDontSee('Private B');
        $this->actingAs($this->staff)->get(route('employees.show', $this->employee))->assertOk()->assertDontSee('SECRET-12345');
        $this->get(route('employees.show', ['employee' => $this->employee, 'reveal_sensitive' => 1]))->assertOk()->assertSee('SECRET-12345');
        $this->get(route('employees.show', $this->outsider))->assertForbidden();
    }

    public function test_profile_update_records_assignment_history_without_logging_secret_values(): void
    {
        $data = ['branch_id' => $this->branch->id, 'team_id' => $this->team->id, 'reason' => 'Bổ sung hồ sơ', 'identity_number' => 'PRIVATE-IDENTITY', 'date_of_birth' => '1995-01-02'];
        $this->actingAs($this->hr)->put(route('hr-profiles.update', $this->employee), $data)->assertRedirect()->assertSessionHasNoErrors();
        $otherTeam = Team::create(['branch_id' => $this->branch->id, 'code' => 'BAR', 'name' => 'Bar']);
        $this->put(route('hr-profiles.update', $this->employee), array_replace($data, ['team_id' => $otherTeam->id, 'reason' => 'Điều chuyển']))->assertRedirect();
        $this->assertSame(2, $this->employee->assignments()->count());
        $this->assertSame(1, $this->employee->assignments()->whereNull('effective_to')->count());
        $this->assertDatabaseHas('employees', ['id' => $this->employee->id, 'team_id' => $otherTeam->id]);
        $this->assertStringNotContainsString('PRIVATE-IDENTITY', Activity::where('description', 'updated_hr_profile')->get()->toJson());
    }

    public function test_profile_rejects_team_from_another_branch(): void
    {
        $team = Team::create(['branch_id' => $this->outsider->branch_id, 'code' => 'OTHER', 'name' => 'Other']);
        $this->actingAs($this->hr)->put(route('hr-profiles.update', $this->employee), ['branch_id' => $this->branch->id, 'team_id' => $team->id, 'reason' => 'Wrong'])
            ->assertSessionHasErrors('team_id');
    }

    public function test_contract_files_are_private_and_authorized_per_employee(): void
    {
        $this->actingAs($this->hr)->post(route('hr-contracts.store'), ['employee_id' => $this->employee->id, 'number' => 'HD-01', 'type' => 'Chính thức',
            'starts_on' => today()->toDateString(), 'file' => UploadedFile::fake()->create('contract.pdf', 10, 'application/pdf')])->assertRedirect()->assertSessionHasNoErrors();
        $contract = EmployeeContract::firstOrFail();
        Storage::disk('local')->assertExists($contract->file_path);
        $this->get(route('hr-contracts.index'))->assertOk()->assertSee('HD-01');
        $this->actingAs($this->staff)->get(route('hr-contracts.download', $contract))->assertDownload('contract.pdf');
        $contract->update(['employee_id' => $this->outsider->id]);
        $this->get(route('hr-contracts.download', $contract))->assertForbidden();
        $this->actingAs($this->manager)->get(route('hr-contracts.download', $contract))->assertForbidden();
    }

    public function test_published_document_is_immutable_and_acknowledgement_is_per_version(): void
    {
        $version = $this->publishDocument();
        $this->post(route('hr-documents.publish', $version))->assertRedirect();
        $this->assertSame(2, $version->recipients()->count());
        $this->actingAs($this->staff)->get(route('hr-documents.show', $version))->assertOk();
        $this->assertNotNull($version->recipients()->where('employee_id', $this->employee->id)->first()->opened_at);
        $this->assertNull($version->recipients()->where('employee_id', $this->employee->id)->first()->acknowledged_at);
        $this->post(route('hr-documents.acknowledge', $version))->assertRedirect();
        $ack = $version->recipients()->where('employee_id', $this->employee->id)->first()->acknowledged_at;
        $this->post(route('hr-documents.acknowledge', $version))->assertRedirect();
        $this->assertEquals($ack, $version->recipients()->where('employee_id', $this->employee->id)->first()->acknowledged_at);
        $this->actingAs($this->hr)->put(route('hr-documents.update', $version->document_id), $this->documentData(['content' => 'Bản hai bí mật', 'title' => 'Draft secret']))->assertRedirect();
        $this->assertSame('Nội dung bản một', $version->refresh()->content);
        $draft = $version->document->versions()->where('number', 2)->firstOrFail();
        $this->actingAs($this->staff)->get(route('hr-documents.index'))->assertSee('SOP Service')->assertDontSee('Draft secret');
        $this->get(route('hr-documents.index', ['search' => 'Draft secret']))->assertDontSee('SOP Service');
        $this->get(route('hr-documents.show', $draft))->assertForbidden();
        $this->actingAs($this->hr)->post(route('hr-documents.publish', $draft))->assertRedirect();
        $this->assertNull($draft->recipients()->where('employee_id', $this->employee->id)->firstOrFail()->acknowledged_at);
    }

    public function test_manager_cannot_target_other_branches_or_modify_their_documents(): void
    {
        $this->actingAs($this->manager)->post(route('hr-documents.store'), $this->documentData(['target' => 'employees', 'target_ids' => [$this->outsider->id]]))->assertSessionHasErrors('target_ids');
        $version = $this->publishDocument();
        $this->actingAs($this->manager)->put(route('hr-documents.update', $version->document_id), $this->documentData())->assertForbidden();
        $this->post(route('hr-documents.publish', $version))->assertForbidden();
    }

    public function test_document_snapshot_survives_transfer_and_new_employees_are_not_added(): void
    {
        $version = $this->publishDocument();
        $this->employee->update(['team_id' => null]);
        Employee::create(['code' => 'NEW', 'name' => 'New person', 'branch_id' => $this->branch->id, 'team_id' => $this->team->id, 'is_active' => true]);
        $this->actingAs($this->hr)->post(route('hr-documents.publish', $version))->assertRedirect();
        $this->assertSame(2, $version->recipients()->count());
        $this->actingAs($this->staff)->get(route('hr-documents.show', $version))->assertOk();
    }

    public function test_announcements_are_immutable_after_send_and_receipts_are_idempotent(): void
    {
        $this->actingAs($this->hr)->post(route('hr-announcements.store'), $this->announcementData())->assertRedirect();
        $announcement = Announcement::firstOrFail();
        $this->post(route('hr-announcements.send', $announcement))->assertRedirect();
        $this->post(route('hr-announcements.send', $announcement))->assertRedirect();
        $this->assertSame(2, $announcement->recipients()->count());
        $this->put(route('hr-announcements.update', $announcement), $this->announcementData(['body' => 'Changed']))->assertStatus(409);
        $this->actingAs($this->staff)->get(route('hr-announcements.show', $announcement))->assertOk();
        $row = $announcement->recipients()->where('employee_id', $this->employee->id)->firstOrFail();
        $this->assertNotNull($row->opened_at);
        $this->assertNull($row->acknowledged_at);
        $this->post(route('hr-announcements.acknowledge', $announcement))->assertRedirect();
        $this->post(route('hr-announcements.acknowledge', $announcement))->assertRedirect();
        $this->assertNotNull($row->refresh()->acknowledged_at);
        $this->actingAs($this->hr)->post(route('hr-announcements.withdraw', $announcement))->assertRedirect();
        $this->actingAs($this->staff)->get(route('hr-announcements.show', $announcement))->assertForbidden();
    }

    public function test_sent_announcement_can_be_copied_to_a_draft_without_reusing_recipients(): void
    {
        $this->actingAs($this->hr)->post(route('hr-announcements.store'), $this->announcementData())->assertRedirect();
        $original = Announcement::firstOrFail();
        $this->post(route('hr-announcements.send', $original))->assertRedirect();
        $this->actingAs($this->staff)->post(route('hr-announcements.duplicate', $original))->assertForbidden();
        $this->actingAs($this->hr)->post(route('hr-announcements.duplicate', $original))->assertRedirect();
        $copy = Announcement::whereKeyNot($original->id)->firstOrFail();
        $this->assertSame('draft', $copy->status);
        $this->assertSame($original->body, $copy->body);
        $this->assertSame(['target' => 'employees', 'target_ids' => []], $copy->audience);
        $this->assertSame(0, $copy->recipients()->count());
        $this->assertSame(2, $original->recipients()->count());
        $this->assertSame('sent', $original->refresh()->status);
    }

    public function test_announcement_rich_text_is_sanitized_and_visible_to_the_recipient(): void
    {
        $this->actingAs($this->hr)->post(route('hr-announcements.store'), $this->announcementData([
            'body' => 'Quan trọng: đọc thông báo',
            'body_html' => '<p><strong>Quan trọng</strong>: đọc thông báo</p><a href="https://example.com">Liên kết</a><script>alert(1)</script><img src=x onerror=alert(1)>',
        ]))->assertRedirect();
        $announcement = Announcement::firstOrFail();
        $this->assertStringContainsString('<strong>Quan trọng</strong>', $announcement->body_html);
        $this->assertStringNotContainsString('<script', $announcement->body_html);
        $this->assertStringNotContainsString('onerror', $announcement->body_html);
        $this->post(route('hr-announcements.send', $announcement))->assertRedirect();
        $this->actingAs($this->staff)->get(route('hr-announcements.show', $announcement))
            ->assertOk()->assertSee('<strong>Quan trọng</strong>', false)->assertSee('https://example.com');
    }

    public function test_announcement_image_is_visible_only_to_authorized_recipients(): void
    {
        $this->actingAs($this->hr)->post(route('hr-announcements.store'), $this->announcementData([
            'image' => UploadedFile::fake()->image('notice.png'),
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $announcement = Announcement::firstOrFail();
        Storage::disk('local')->assertExists($announcement->image_path);
        $this->post(route('hr-announcements.send', $announcement))->assertRedirect();
        $this->actingAs($this->staff)->get(route('hr-announcements.show', $announcement))
            ->assertOk()->assertSee(route('hr-announcements.image', $announcement));
        $this->get(route('hr-announcements.image', $announcement))->assertOk();
        $otherUser = User::factory()->create();
        $otherUser->assignRole('staff');
        $this->actingAs($otherUser)->get(route('hr-announcements.image', $announcement))->assertForbidden();
    }

    public function test_scheduled_delivery_and_retries_do_not_duplicate_notifications(): void
    {
        $version = $this->publishDocument();
        $this->post(route('hr-announcements.store'), $this->announcementData(['scheduled_at' => now()->addHour()->format('Y-m-d H:i:s')]))->assertRedirect();
        $announcement = Announcement::firstOrFail();
        $this->post(route('hr-announcements.send', $announcement))->assertRedirect();
        $this->assertSame('scheduled', $announcement->refresh()->status);
        $service = app(HrPublicationService::class);
        $service->deliver();
        $this->assertSame(2, Notification::where('type', 'hr_document')->count());
        $this->assertSame(0, Notification::where('type', 'hr_announcement')->count());
        $this->travel(2)->hours();
        $service->deliver();
        $service->deliver();
        $this->assertSame('sent', $announcement->refresh()->status);
        $this->assertSame(2, Notification::where('type', 'hr_announcement')->count());
        $this->assertSame(2, Notification::where('type', 'hr_document')->count());
    }

    public function test_unassigned_staff_cannot_read_or_acknowledge_content(): void
    {
        $version = $this->publishDocument();
        $outsider = User::factory()->create();
        $outsider->assignRole('staff');
        $this->outsider->update(['user_id' => $outsider->id]);
        $this->actingAs($outsider)->get(route('hr-documents.show', $version))->assertForbidden();
        $this->post(route('hr-documents.acknowledge', $version))->assertNotFound();
    }

    public function test_unsafe_file_types_and_invalid_dates_are_rejected(): void
    {
        $this->actingAs($this->hr)->post(route('hr-documents.store'), $this->documentData(['file' => UploadedFile::fake()->create('attack.html', 1, 'text/html')]))->assertSessionHasErrors('file');
        $this->post(route('hr-documents.store'), $this->documentData(['effective_to' => today()->subDay()->toDateString()]))->assertSessionHasErrors('effective_to');
        $this->post(route('hr-documents.store'), $this->documentData(['effective_to' => today()->addDays(2)->toDateString()]))->assertSessionHasErrors('due_on');
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_employee_files_require_sensitive_permission_and_allow_the_owner_to_download(): void
    {
        $this->actingAs($this->hr)->post(route('hr-files.store', $this->employee), [
            'label' => 'Hồ sơ mẫu', 'file' => UploadedFile::fake()->create('profile.pdf', 5, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $file = EmployeeFile::firstOrFail();
        $this->get(route('employees.show', ['employee' => $this->employee, 'tab' => 'files']))->assertOk()->assertSee('Tài liệu hồ sơ');
        $this->actingAs($this->manager)->get(route('hr-files.download', $file))->assertForbidden();
        $this->actingAs($this->staff)->get(route('hr-files.download', $file))->assertDownload('profile.pdf');
        $this->actingAs($this->hr)->delete(route('hr-files.destroy', $file))->assertRedirect();
        $this->get(route('hr-files.download', $file))->assertNotFound();
        Storage::disk('local')->assertExists($file->file_path);
    }

    public function test_reminder_jobs_are_repeatable_and_only_notify_authorized_reviewers(): void
    {
        EmployeeContract::create(['employee_id' => $this->employee->id, 'number' => 'SOON', 'type' => 'Test',
            'starts_on' => today()->subMonth(), 'ends_on' => today()->addDays(7)]);
        app(HrReminderService::class)->run();
        app(HrReminderService::class)->run();
        $this->assertSame(1, Notification::where('type', 'hr_contract')->count());
        $this->assertDatabaseHas('notifications', ['type' => 'hr_contract', 'user_id' => $this->hr->id]);
        $this->assertDatabaseMissing('notifications', ['type' => 'hr_contract', 'user_id' => $this->staff->id]);
        $version = $this->publishDocument();
        $this->travel(8)->days();
        app(HrReminderService::class)->run();
        app(HrReminderService::class)->run();
        $this->assertSame(2, Notification::where('type', 'hr_document')->count());
    }

    public function test_archived_or_future_document_cannot_be_acknowledged_or_downloaded(): void
    {
        $this->actingAs($this->hr)->post(route('hr-documents.store'), $this->documentData([
            'effective_from' => today()->addDay()->toDateString(),
            'file' => UploadedFile::fake()->create('sop.pdf', 5, 'application/pdf'),
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $version = Document::firstOrFail()->versions()->firstOrFail();
        $this->post(route('hr-documents.publish', $version))->assertRedirect();
        $this->actingAs($this->staff)->get(route('hr-documents.show', $version))->assertForbidden();
        $this->post(route('hr-documents.acknowledge', $version))->assertForbidden();
        $this->get(route('hr-documents.download', $version))->assertForbidden();
        $this->travel(2)->days();
        $this->get(route('hr-documents.download', $version))->assertDownload('sop.pdf');
        $this->actingAs($this->hr)->post(route('hr-documents.archive', $version->document_id))->assertRedirect();
        $this->actingAs($this->staff)->get(route('hr-documents.download', $version))->assertForbidden();
        $this->post(route('hr-documents.acknowledge', $version))->assertForbidden();
    }

    public function test_snooze_is_server_persisted_and_popup_does_not_mark_read_or_acknowledged(): void
    {
        $this->actingAs($this->hr)->post(route('hr-announcements.store'), $this->announcementData())->assertRedirect();
        $announcement = Announcement::firstOrFail();
        $this->post(route('hr-announcements.send', $announcement))->assertRedirect();
        // employees.index nay thuộc khu vực Nhân sự (cần access-hr): nhân viên thấy popup trên trang tự phục vụ profile.show.
        $this->actingAs($this->staff)->get(route('profile.show'))->assertSee('hr-required-notice', false);
        $row = $announcement->recipients()->where('employee_id', $this->employee->id)->firstOrFail();
        $this->assertNull($row->opened_at);
        $this->assertNull($row->acknowledged_at);
        $this->post(route('hr-announcements.snooze', $announcement))->assertRedirect();
        $this->get(route('profile.show'))->assertDontSee('id="hr-required-notice"', false);
        $this->travel(25)->hours();
        $this->get(route('profile.show'))->assertSee('id="hr-required-notice"', false);
    }

    public function test_linked_document_must_be_assigned_to_all_announcement_recipients(): void
    {
        $version = $this->publishDocument();
        $this->post(route('hr-announcements.store'), $this->announcementData([
            'target' => 'all', 'target_ids' => [], 'document_version_id' => $version->id,
        ]))->assertStatus(422);
        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_manager_without_an_employee_does_not_get_global_hr_access(): void
    {
        $user = User::factory()->create();
        $user->assignRole('manager');
        $this->grantHrAccess($user);
        $this->actingAs($user)->get(route('employees.index'))->assertOk()->assertDontSee('Employee A');
        $this->get(route('employees.show', $this->employee))->assertForbidden();
        $this->post(route('hr-documents.store'), $this->documentData())->assertSessionHasErrors('target_ids');
    }

    public function test_receipt_exports_have_separate_permission_and_scope_checks(): void
    {
        $version = $this->publishDocument();
        $this->get(route('hr-documents.export', $version))->assertDownload('document-v'.$version->id.'-receipts.xlsx');
        $this->actingAs($this->manager)->get(route('hr-documents.export', $version))->assertForbidden();
        $this->manager->givePermissionTo('export-document-receipts');
        $this->get(route('hr-documents.export', $version))->assertForbidden();
        $this->actingAs($this->staff)->get(route('hr-documents.export', $version))->assertForbidden();
    }

    public function test_withdrawal_redacts_the_recipient_inbox_and_stops_queued_push(): void
    {
        $this->actingAs($this->hr)->post(route('hr-announcements.store'), $this->announcementData(['body' => 'PRIVATE-WITHDRAWN-CONTENT']))->assertRedirect();
        $announcement = Announcement::firstOrFail();
        $this->post(route('hr-announcements.send', $announcement))->assertRedirect();
        app(HrPublicationService::class)->deliver();
        $notification = Notification::where('type', 'hr_announcement')->where('user_id', $this->staff->id)->firstOrFail();
        $this->post(route('hr-announcements.withdraw', $announcement))->assertRedirect();
        $this->assertStringNotContainsString('PRIVATE-WITHDRAWN-CONTENT', $notification->refresh()->body);
        $this->assertNull($notification->data);
        $push = $this->mock(PushNotificationService::class);
        $push->shouldNotReceive('sendToUser');
        (new SendHrPush($notification->id))->handle($push);
    }

    public function test_existing_employee_edit_flow_also_records_assignment_history(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'edit-employees', 'guard_name' => 'web']);
        $this->hr->givePermissionTo($permission);
        $team = Team::create(['branch_id' => $this->branch->id, 'code' => 'LEGACY-BAR', 'name' => 'Bar']);
        $this->actingAs($this->hr)->put(route('employees.update', $this->employee), [
            'code' => $this->employee->code, 'name' => $this->employee->name, 'branch_id' => $this->branch->id,
            'team_id' => $team->id, 'employment_type' => 'full_time', 'is_active' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, $this->employee->assignments()->count());
        $this->assertSame(1, $this->employee->assignments()->whereNull('effective_to')->count());
        $this->assertDatabaseHas('employees', ['id' => $this->employee->id, 'team_id' => $team->id]);
    }

    public function test_deleting_an_inbox_notification_does_not_make_dispatcher_send_it_again(): void
    {
        $this->publishDocument();
        $this->post(route('hr-announcements.store'), $this->announcementData())->assertRedirect();
        $this->post(route('hr-announcements.send', Announcement::firstOrFail()))->assertRedirect();
        app(HrPublicationService::class)->deliver();
        $ids = Notification::where('user_id', $this->staff->id)->pluck('id');
        $this->assertSame(2, $ids->count());
        Notification::whereIn('id', $ids)->delete();
        app(HrPublicationService::class)->deliver();
        $this->assertSame(0, Notification::where('user_id', $this->staff->id)->count());
    }

    public function test_complete_profile_information_round_trips_and_keeps_account_identity_in_sync(): void
    {
        $data = [
            'name' => 'Nhân viên cập nhật', 'phone' => '0901234567', 'email' => 'updated@example.test',
            'employment_type' => 'part_time', 'joined_at' => '2026-01-15',
            'date_of_birth' => '1995-04-12', 'gender' => 'male', 'identity_number' => '001095000001',
            'identity_issued_on' => '2021-04-06', 'ethnicity' => 'Kinh', 'hometown' => 'Hà Nội',
            'address' => 'Địa chỉ thử nghiệm', 'education_level' => 'Thạc sĩ', 'marital_status' => 'married',
            'dependents_count' => 0, 'young_children_count' => 1,
            'emergency_name' => 'Người liên hệ', 'emergency_relationship' => 'Vợ', 'emergency_phone' => '0900000201',
            'insurance_number' => '0199000001', 'bank_name' => 'Ngân hàng mẫu', 'bank_account' => '999900001111',
            'tax_number' => '0123456789', 'branch_id' => $this->branch->id, 'team_id' => $this->team->id,
        ];
        $this->actingAs($this->hr)->put(route('hr-profiles.update', $this->employee), $data)->assertRedirect()->assertSessionHasNoErrors();
        $profile = $this->employee->hrProfile()->firstOrFail();
        $this->assertSame('2021-04-06', $profile->identity_issued_on->toDateString());
        $this->assertSame(0, $profile->dependents_count);
        $this->assertSame(1, $profile->young_children_count);
        $this->assertSame('Thạc sĩ', $profile->education_level);
        $this->assertSame('001095000001', $profile->identity_number);
        $this->assertDatabaseHas('employees', ['id' => $this->employee->id, 'name' => $data['name'], 'phone' => $data['phone'], 'email' => $data['email'], 'employment_type' => 'part_time']);
        $this->assertDatabaseHas('users', ['id' => $this->staff->id, 'name' => $data['name'], 'email' => $data['email']]);
        $this->get(route('employees.index'))->assertOk()->assertSee('Số con từ 6 tuổi trở xuống')->assertSee('data-modal-footer', false);
        $this->get(route('employees.show', ['employee' => $this->employee, 'reveal_sensitive' => 1]))->assertOk()->assertSee('Thạc sĩ')->assertSee('06/04/2021');
    }

    public function test_profile_rejects_duplicate_account_email_negative_dependents_and_invalid_issue_date_atomically(): void
    {
        $other = User::factory()->create();
        $base = ['branch_id' => $this->branch->id, 'team_id' => $this->team->id, 'reason' => 'Validation', 'name' => 'Must not change'];
        $this->actingAs($this->hr)->put(route('hr-profiles.update', $this->employee), $base + ['email' => $other->email])->assertSessionHasErrors('email');
        $this->put(route('hr-profiles.update', $this->employee), $base + ['dependents_count' => -1])->assertSessionHasErrors('dependents_count');
        $this->put(route('hr-profiles.update', $this->employee), $base + ['date_of_birth' => '2000-01-01', 'identity_issued_on' => '1999-01-01'])->assertSessionHasErrors('identity_issued_on');
        $this->assertDatabaseHas('employees', ['id' => $this->employee->id, 'name' => 'Employee A']);
    }

    public function test_profile_edit_permission_does_not_grant_access_to_sensitive_family_fields(): void
    {
        $this->manager->givePermissionTo('edit-hr-profiles');
        $this->actingAs($this->manager)->put(route('hr-profiles.update', $this->employee), [
            'branch_id' => $this->branch->id, 'team_id' => $this->team->id, 'reason' => 'Denied',
            'dependents_count' => 1, 'identity_issued_on' => '2021-01-01',
        ])->assertSessionHasErrors(['dependents_count', 'identity_issued_on']);
    }

    public function test_resignation_is_authorized_idempotent_and_retains_employee_history(): void
    {
        $shift = Shift::create(['code' => 'HR-RESIGN', 'name' => 'Demo', 'start_time' => '08:00', 'end_time' => '16:00', 'work_mode' => 'onsite', 'is_active' => true]);
        $schedule = ShiftSchedule::create(['employee_id' => $this->employee->id, 'shift_id' => $shift->id, 'work_date' => today()->addDay(), 'status' => 'scheduled', 'assignment_type' => 'fixed', 'assigned_by' => $this->hr->id]);
        $this->staff->createToken('test');
        $this->actingAs($this->staff)->post(route('hr-profiles.resign', $this->employee), ['reason' => 'No permission'])->assertForbidden();
        $this->actingAs($this->hr)->post(route('hr-profiles.resign', $this->employee), ['reason' => 'Theo yêu cầu nhân viên'])->assertRedirect();
        $this->post(route('hr-profiles.resign', $this->employee), ['reason' => 'Duplicate'])->assertRedirect();
        $this->assertFalse($this->employee->refresh()->is_active);
        $this->assertSame('inactive', $this->staff->refresh()->status);
        $this->assertSame('cancelled', $schedule->refresh()->status);
        $this->assertSame(0, $this->staff->tokens()->count());
        $this->assertSame(1, Activity::where('description', 'resigned_employee')->count());
        $this->assertNotNull(Employee::find($this->employee->id));
    }

    public function test_legacy_profile_urls_redirect_to_the_single_personnel_module(): void
    {
        $this->actingAs($this->hr)->get(route('hr-profiles.index', ['search' => 'HR-A', 'status' => '1']))
            ->assertRedirect(route('employees.index', ['search' => 'HR-A', 'status' => '1']));
        $this->get(route('hr-profiles.show', ['employee' => $this->employee, 'reveal_sensitive' => 1]))
            ->assertRedirect(route('employees.show', ['employee' => $this->employee, 'reveal_sensitive' => 1]));
    }

    public function test_personnel_create_saves_account_and_full_profile_together(): void
    {
        $this->actingAs($this->hr)->post(route('employees.store'), [
            'code' => 'HR-NEW', 'name' => 'New person', 'email' => 'personnel@example.test',
            'branch_id' => $this->branch->id, 'team_id' => $this->team->id, 'employment_type' => 'full_time',
            'date_of_birth' => '1995-01-02', 'identity_number' => 'TEST-001', 'identity_issued_on' => '2020-02-03',
            'address' => 'Test address', 'emergency_name' => 'Test contact', 'emergency_phone' => '0900000000',
            'dependents_count' => 2, 'bank_name' => 'Test bank', 'bank_account' => 'TEST-BANK',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $employee = Employee::where('code', 'HR-NEW')->firstOrFail();
        $this->assertSame('personnel@example.test', $employee->user->email);
        $this->assertSame('TEST-001', $employee->hrProfile->identity_number);
        $this->assertSame('TEST-BANK', $employee->hrProfile->bank_account);
        $this->assertSame(2, $employee->hrProfile->dependents_count);
        $this->assertSame(1, $employee->scores()->count());
    }

    public function test_personnel_update_saves_full_profile_and_account_through_one_form(): void
    {
        $this->actingAs($this->hr)->put(route('employees.update', $this->employee), [
            'code' => $this->employee->code, 'name' => 'Updated person', 'email' => 'updated-personnel@example.test',
            'branch_id' => $this->branch->id, 'team_id' => $this->team->id, 'employment_type' => 'part_time',
            'ethnicity' => 'Kinh', 'education_level' => 'University', 'bank_account' => 'TEST-UPDATED',
        ])->assertSessionHasNoErrors()->assertRedirect(route('employees.index'));
        $this->assertSame('Updated person', $this->staff->fresh()->name);
        $this->assertSame('updated-personnel@example.test', $this->staff->fresh()->email);
        $this->assertSame('TEST-UPDATED', $this->employee->fresh()->hrProfile->bank_account);
        $this->assertSame(1, $this->employee->assignments()->count());
    }

    public function test_personnel_detail_tabs_keep_related_data_in_the_same_record(): void
    {
        EmployeeContract::create(['employee_id' => $this->employee->id, 'number' => 'HR-PERSON-CONTRACT', 'type' => 'full_time', 'starts_on' => '2026-01-01', 'created_by' => $this->hr->id]);
        $this->actingAs($this->hr)->get(route('employees.show', $this->employee))->assertOk()->assertSee('Thông tin cá nhân');
        $this->get(route('employees.show', ['employee' => $this->employee, 'tab' => 'contracts']))->assertOk()->assertSee('HR-PERSON-CONTRACT');
        $this->get(route('employees.show', ['employee' => $this->employee, 'tab' => 'files']))->assertOk()->assertSee('Tài liệu hồ sơ');
        $this->get(route('employees.show', ['employee' => $this->employee, 'tab' => 'attendance']))->assertOk()->assertSee('Lịch sử chấm công');
        $this->get(route('employees.show', ['employee' => $this->employee, 'tab' => 'performance']))->assertOk()->assertSee('Tổng điểm');
        foreach (['information', 'contracts', 'files', 'attendance', 'performance'] as $tab) {
            $this->actingAs($this->staff)->get(route('employees.show', ['employee' => $this->outsider, 'tab' => $tab]))->assertForbidden();
        }
    }

    public function test_unified_personnel_update_cannot_write_protected_fields_without_permission(): void
    {
        $this->manager->givePermissionTo('edit-hr-profiles');
        $this->actingAs($this->manager)->put(route('employees.update', $this->employee), [
            'code' => $this->employee->code, 'name' => 'Unauthorized change', 'branch_id' => $this->branch->id,
            'team_id' => $this->team->id, 'employment_type' => 'full_time', 'bank_account' => 'PROTECTED',
        ])->assertSessionHasErrors('bank_account');
        $this->assertSame('Employee A', $this->employee->fresh()->name);
        $this->assertNull($this->employee->fresh()->hrProfile);
    }
}
