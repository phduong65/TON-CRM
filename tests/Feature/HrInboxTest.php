<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\HrAlertRule;
use App\Models\HrRecurringTask;
use App\Models\HrTaskResolution;
use App\Models\LeaveRequest;
use App\Models\Team;
use App\Models\User;
use App\Services\Hr\Inbox\HrInboxService;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\Unit\HrInbox\InboxTestCase;

class HrInboxTest extends InboxTestCase
{
    private User $hr;

    private User $staff;

    private Branch $other;

    private User $otherManager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hr = User::factory()->create();
        $this->hr->assignRole('hr');
        $this->staff = User::factory()->create();
        $this->staff->assignRole('staff');
        $this->other = Branch::create(['name' => 'Branch B', 'code' => 'BB', 'is_active' => true]);
        $otherTeam = Team::create(['branch_id' => $this->other->id, 'name' => 'Team B', 'code' => 'TB', 'is_active' => true, 'is_office' => true]);
        $this->otherManager = User::factory()->create();
        $this->otherManager->assignRole('manager');
        $this->grantHrAccess($this->otherManager);
        $this->emp(['user_id' => $this->otherManager->id, 'branch_id' => $this->other->id, 'team_id' => $otherTeam->id]);
    }

    private function expiredTaskKey(): string
    {
        $c = $this->contract($this->emp(), ['starts_on' => '2025-01-01', 'ends_on' => '2026-11-01']);

        return "contract_expired:{$c->id}";
    }

    private function protectedRoutes(): array
    {
        $rt = HrRecurringTask::create(['name' => 'X', 'day_of_month' => 5, 'remind_before_days' => 1]);
        $res = HrTaskResolution::create(['task_key' => 'k', 'task_type' => 't', 'resolved_at' => now()]);

        return [
            ['get', route('hr-inbox.index')], ['get', route('hr-recurring-tasks.index')], ['get', route('hr-inbox.export')], ['post', route('hr-inbox.resolve')],
            ['put', route('hr-inbox.alert-rules')], ['post', route('hr-recurring-tasks.store')],
            ['put', route('hr-recurring-tasks.update', $rt)], ['delete', route('hr-recurring-tasks.destroy', $rt)],
            ['delete', route('hr-inbox.unresolve', $res)],
        ];
    }

    public function test_guest_is_redirected_to_login(): void
    {
        foreach ($this->protectedRoutes() as [$method, $url]) {
            $this->{$method}($url)->assertRedirect(route('login'));
        }
    }

    public function test_user_without_permission_gets_403(): void
    {
        foreach ($this->protectedRoutes() as [$method, $url]) {
            $this->actingAs($this->staff)->{$method}($url)->assertForbidden();
        }
    }

    public function test_recurring_tasks_have_a_separate_page(): void
    {
        HrRecurringTask::create(['name' => 'Công việc định kỳ mẫu', 'day_of_month' => 5, 'remind_before_days' => 3, 'is_active' => true]);

        $this->actingAs($this->admin)->get(route('hr-recurring-tasks.index'))->assertOk()
            ->assertSee('Công việc định kỳ mẫu')->assertSee('Thiết lập');
        $this->actingAs($this->admin)->get(route('hr-inbox.index'))->assertOk()
            ->assertDontSee('id="recurringManage"', false);
    }

    public function test_manager_cannot_manage_settings_or_export(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole('manager');
        $this->grantHrAccess($manager);
        $this->actingAs($manager)->get(route('hr-inbox.export'))->assertForbidden();
        $this->actingAs($manager)->put(route('hr-inbox.alert-rules'))->assertForbidden();
        $this->actingAs($manager)->post(route('hr-recurring-tasks.store'))->assertForbidden();
        $this->actingAs($manager)->get(route('hr-inbox.index'))->assertOk();
    }

    public function test_page_shows_tasks_and_summary(): void
    {
        $e = $this->emp(['name' => 'Nguyễn Văn Hợp']);
        $this->contract($e, ['starts_on' => '2025-01-01', 'ends_on' => '2026-11-01']);

        $this->actingAs($this->admin)->get(route('hr-inbox.index'))->assertOk()
            ->assertSee('Việc cần xử lý')->assertSee('Nguyễn Văn Hợp')->assertSee('đã hết hạn')->assertSee('Quá 17 ngày');
        $this->actingAs($this->admin)->get(route('hr-inbox.index', ['due' => '7']))->assertOk()->assertDontSee('Nguyễn Văn Hợp');
    }

    public function test_demo_seeder_creates_reusable_sample_alerts(): void
    {
        $this->seed(\Database\Seeders\HrInboxCardDemoSeeder::class);
        $this->seed(\Database\Seeders\HrInboxCardDemoSeeder::class);

        $this->assertSame(4, Employee::where('code', 'like', 'INBOX-DEMO-%')->count());
        $this->assertSame(3, \App\Models\EmployeeContract::where('number', 'like', 'INBOX-DEMO-%')->count());
        $this->assertSame(1, LeaveRequest::where('code', 'like', 'INBOX-DEMO-%')->count());
        $this->assertSame(2, \App\Models\Asset::where('code', 'like', 'INBOX-DEMO-%')->count());
        $this->actingAs($this->admin)->get(route('hr-inbox.index'))
            ->assertOk()->assertSee('Ngô Văn Hiếu (mẫu)')->assertSee('Google Workspace (mẫu)');
    }

    public function test_task_card_shows_employee_avatar_and_profile_when_authorized(): void
    {
        $account = User::factory()->create();
        $account->forceFill(['avatar' => 'avatars/inbox-test.png'])->save();
        $employee = $this->emp(['user_id' => $account->id, 'name' => 'Nhân viên có ảnh']);
        $this->contract($employee, ['starts_on' => '2025-01-01', 'ends_on' => '2026-11-01']);

        $this->actingAs($this->admin)->get(route('hr-inbox.index'))->assertOk()
            ->assertSee('Nhân viên có ảnh')
            ->assertSee('avatars/inbox-test.png', false)
            ->assertSee(route('employees.show', $employee), false);
    }

    public function test_renewed_contract_and_approved_leave_do_not_appear(): void
    {
        $e = $this->emp(['name' => 'Người Đã Gia Hạn']);
        $this->contract($e, ['ends_on' => '2026-12-05']);
        $this->contract($e, ['starts_on' => '2026-12-06', 'ends_on' => '2027-12-05']);
        LeaveRequest::create(['code' => 'LVX', 'employee_id' => $e->id, 'date_from' => '2026-11-10', 'date_to' => '2026-11-10', 'type' => 'annual', 'reason' => 'x', 'status' => 'approved']);

        $this->actingAs($this->admin)->get(route('hr-inbox.index'))->assertOk()->assertDontSee('Người Đã Gia Hạn');
    }

    public function test_alert_rule_override_takes_effect_and_disabling_hides_task(): void
    {
        $e = $this->emp(['name' => 'Người Hết Hạn Xa']);
        $this->contract($e, ['ends_on' => '2026-12-30']);
        $this->actingAs($this->admin)->get(route('hr-inbox.index'))->assertDontSee('Người Hết Hạn Xa');

        $this->actingAs($this->admin)->put(route('hr-inbox.alert-rules'), ['rules' => ['contract_expiring' => ['enabled' => 1, 'params' => ['days' => 60, 'urgent_days' => 7]]]])
            ->assertRedirect(route('hr-inbox.index'));
        $this->assertSame(60, HrAlertRule::where('type', 'contract_expiring')->first()->params['days']);
        $this->assertSame(1, Activity::where('description', 'updated_hr_alert_rules')->count());
        $this->actingAs($this->admin)->get(route('hr-inbox.index'))->assertSee('Người Hết Hạn Xa');

        $this->actingAs($this->admin)->put(route('hr-inbox.alert-rules'), ['rules' => ['contract_expiring' => ['enabled' => 0]]]);
        $this->actingAs($this->admin)->get(route('hr-inbox.index'))->assertDontSee('Người Hết Hạn Xa');
    }

    public function test_alert_rule_validates_param_range(): void
    {
        $this->actingAs($this->admin)->putJson(route('hr-inbox.alert-rules'), ['rules' => ['contract_expiring' => ['enabled' => 1, 'params' => ['days' => 99999]]]])
            ->assertStatus(422);
    }

    public function test_resolve_creates_record_and_activity_and_is_idempotent(): void
    {
        $key = $this->expiredTaskKey();

        $this->actingAs($this->admin)->post(route('hr-inbox.resolve'), ['task_key' => $key, 'note' => 'Đã gia hạn'])->assertRedirect();
        $this->actingAs($this->admin)->post(route('hr-inbox.resolve'), ['task_key' => $key])->assertRedirect();

        $this->assertSame(1, HrTaskResolution::where('task_key', $key)->count());
        $this->assertSame(1, Activity::where('description', 'resolved_hr_task')->count());
        $this->assertSame('contract_expired_unrenewed', HrTaskResolution::first()->task_type);
        $this->assertSame(1, (new HrInboxService)->summary($this->admin)['resolved']);
        $this->actingAs($this->admin)->get(route('hr-inbox.index'))->assertSee('0/1');
    }

    public function test_resolve_unknown_or_out_of_scope_key_is_404(): void
    {
        $key = $this->expiredTaskKey();
        $this->actingAs($this->admin)->post(route('hr-inbox.resolve'), ['task_key' => 'contract_expired:99999'])->assertNotFound();
        $this->actingAs($this->admin)->post(route('hr-inbox.resolve'), ['task_key' => 'khong-ton-tai'])->assertNotFound();
        $this->actingAs($this->otherManager)->post(route('hr-inbox.resolve'), ['task_key' => $key])->assertNotFound();
        $this->assertSame(0, HrTaskResolution::count());
    }

    public function test_unresolve_removes_record_with_scope_check(): void
    {
        $key = $this->expiredTaskKey();
        $this->actingAs($this->admin)->post(route('hr-inbox.resolve'), ['task_key' => $key]);
        $resolution = HrTaskResolution::first();

        $this->actingAs($this->otherManager)->delete(route('hr-inbox.unresolve', $resolution))->assertNotFound();
        $this->assertSame(1, HrTaskResolution::count());

        $this->actingAs($this->admin)->delete(route('hr-inbox.unresolve', $resolution))->assertRedirect();
        $this->assertSame(0, HrTaskResolution::count());
        $this->assertSame(1, Activity::where('description', 'unresolved_hr_task')->count());
    }

    public function test_action_url_is_hidden_when_user_lacks_action_permission(): void
    {
        $this->seed(\Database\Seeders\LeaveSwapPermissionsSeeder::class);
        $e = $this->emp();
        LeaveRequest::create(['code' => 'LVP', 'employee_id' => $e->id, 'date_from' => '2026-11-10', 'date_to' => '2026-11-10', 'type' => 'annual', 'reason' => 'x', 'status' => 'pending']);

        // Role hr nay được HrRoleOperationalPermissionsSeeder cấp quyền duyệt đơn nghỉ; thu hồi để kiểm tra đúng ca "thiếu quyền hành động".
        \Spatie\Permission\Models\Role::findByName('hr')->revokePermissionTo(['view-leave-requests', 'approve-leave-requests']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->hr->unsetRelation('roles')->unsetRelation('permissions');

        $hrTask = (new HrInboxService)->allTasks($this->hr)->firstWhere('type', 'leave_pending_overdue');
        $adminTask = (new HrInboxService)->allTasks($this->admin)->firstWhere('type', 'leave_pending_overdue');

        $this->assertNotNull($hrTask);
        $this->assertNull($hrTask->actionUrl);
        $this->assertNotNull($adminTask->actionUrl);
    }

    public function test_scope_limits_manager_to_own_branch(): void
    {
        $this->contract($this->emp(['name' => 'Người Chi Nhánh A']), ['starts_on' => '2025-01-01', 'ends_on' => '2026-11-01']);

        $this->actingAs($this->otherManager)->get(route('hr-inbox.index'))->assertOk()->assertDontSee('Người Chi Nhánh A');
        $this->actingAs($this->hr)->get(route('hr-inbox.index'))->assertSee('Người Chi Nhánh A');
    }

    public function test_recurring_task_crud_and_whitelist(): void
    {
        $payload = ['name' => 'Chốt công', 'day_of_month' => 25, 'remind_before_days' => 3, 'shift_weekend' => 1, 'is_active' => 1, 'target_route' => 'timesheet-confirmations.index'];

        $this->actingAs($this->admin)->post(route('hr-recurring-tasks.store'), $payload)->assertRedirect(route('hr-recurring-tasks.index'));
        $task = HrRecurringTask::first();
        $this->assertSame('Chốt công', $task->name);

        $this->actingAs($this->admin)->putJson(route('hr-recurring-tasks.update', $task), array_merge($payload, ['name' => 'Chốt công mới']))->assertRedirect();
        $this->assertSame('Chốt công mới', $task->fresh()->name);

        $this->actingAs($this->admin)->postJson(route('hr-recurring-tasks.store'), array_merge($payload, ['target_route' => 'users.index']))->assertStatus(422)->assertJsonValidationErrors('target_route');
        $this->actingAs($this->admin)->postJson(route('hr-recurring-tasks.store'), array_merge($payload, ['day_of_month' => 32]))->assertStatus(422);

        $this->actingAs($this->admin)->delete(route('hr-recurring-tasks.destroy', $task))->assertRedirect();
        $this->assertSoftDeleted($task);
        $this->assertSame(3, Activity::whereIn('description', ['created_hr_recurring_task', 'updated_hr_recurring_task', 'deleted_hr_recurring_task'])->count());
    }

    public function test_recurring_task_rejects_unknown_branch(): void
    {
        $payload = ['name' => 'X', 'day_of_month' => 5, 'remind_before_days' => 1, 'branch_id' => 99999];
        $this->actingAs($this->hr)->postJson(route('hr-recurring-tasks.store'), $payload)->assertStatus(422)->assertJsonValidationErrors('branch_id');
        $this->actingAs($this->hr)->postJson(route('hr-recurring-tasks.store'), ['branch_id' => $this->other->id] + $payload)->assertRedirect();
    }

    public function test_export_returns_xlsx(): void
    {
        $this->expiredTaskKey();

        $response = $this->actingAs($this->admin)->get(route('hr-inbox.export'));

        $response->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));
    }

    public function test_query_count_does_not_grow_with_employee_count(): void
    {
        $this->seedVariety(3);
        $small = $this->countQueries();
        $this->seedVariety(27);
        $large = $this->countQueries();

        $this->assertLessThanOrEqual(2, $large - $small, "3 NV: {$small} query, 30 NV: {$large} query");
    }

    private function seedVariety(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $e = $this->emp();
            $this->contract($e, ['ends_on' => '2026-11-25']);
            \App\Models\EmployeeProfile::create(['employee_id' => $e->id, 'date_of_birth' => '1990-11-20']);
            LeaveRequest::create(['code' => 'Q'.$e->id, 'employee_id' => $e->id, 'date_from' => '2026-11-10', 'date_to' => '2026-11-10', 'type' => 'annual', 'reason' => 'x', 'status' => 'pending']);
            $x = $this->emp();
            $this->contract($x, ['type' => 'probation', 'starts_on' => '2025-01-01', 'ends_on' => '2026-11-01']);
            $this->seedAssets();
            $this->seedPayrollParameter();
            $this->seedStaffing($e);
            $this->seedPayslips($e);
            $this->seedPayouts($e);
            $this->seedInsurance($e);
            $this->seedOnboarding();
            $this->seedResignedOpenAccount();
        }
    }

    /** Dữ liệu cho provider tham số lương: mỗi vòng thêm một tham số chưa xác nhận (khoá lấy lần lượt trong config). */
    private function seedPayrollParameter(): void
    {
        $this->seed(\Database\Seeders\PayrollSettingsPermissionsSeeder::class);
        static $n = 0;
        $keys = array_keys(config('payroll.parameters'));
        \App\Models\PayrollParameter::create(['key' => $keys[$n++ % count($keys)], 'branch_id' => $n % 2 ? $this->branch->id : null, 'value' => 1,
            'effective_from' => '2026-0'.(1 + intdiv($n, count($keys)) % 9).'-01', 'legal_basis' => 'x']);
    }

    /** Dữ liệu cho 3 provider cơ cấu nhân sự (M6b): một bản nháp quá hạn của tháng hiện tại, mỗi vòng thêm một dòng lương đóng thấp và đổi hợp đồng giữa tháng. */
    private function seedStaffing(\App\Models\Employee $employee): void
    {
        $this->seed(\Database\Seeders\PayrollStaffingPermissionsSeeder::class);
        \App\Models\PayrollBranchSetting::firstOrCreate(['branch_id' => $this->branch->id], ['wage_region' => 'I', 'staffing_due_day' => 1]);
        \App\Models\PayrollParameter::firstOrCreate(['key' => 'region.minimum_wage', 'branch_id' => null, 'effective_from' => '2025-01-01'],
            ['value' => ['I' => 4000000, 'II' => 4000000, 'III' => 4000000, 'IV' => 4000000], 'legal_basis' => 'Thử nghiệm']);
        $sheet = \App\Models\PayrollStaffingSheet::firstOrCreate(['branch_id' => $this->branch->id, 'period_start' => '2026-11-01'],
            ['status' => 'draft', 'source' => 'contracts', 'due_on' => '2026-11-05']);
        \App\Models\PayrollStaffingLine::create(['sheet_id' => $sheet->id, 'employee_id' => $employee->id, 'base_salary' => 1000000, 'insured_salary' => 1000000,
            'is_insured' => true, 'warnings' => ['contract_changed_mid_month']]);
    }

    /** Dữ liệu cho 2 provider bảng lương, phiếu lương (M6c): kỳ đã chốt có chấm công đổi sau chốt, mỗi vòng thêm dòng lương, phiếu và câu hỏi cũ chưa trả lời. */
    private function seedPayslips(\App\Models\Employee $employee): void
    {
        $this->seed(\Database\Seeders\PayrollPermissionsSeeder::class);
        $sheet = \App\Models\PayrollStaffingSheet::firstOrCreate(['branch_id' => $this->branch->id, 'period_start' => '2026-10-01'], ['status' => 'approved', 'source' => 'manual']);
        $period = \App\Models\PayrollPeriod::firstOrCreate(['branch_id' => $this->branch->id, 'period_start' => '2026-10-01'],
            ['period_end' => '2026-10-31', 'staffing_sheet_id' => $sheet->id, 'status' => 'approved', 'locked_at' => '2026-11-10 08:00:00']);
        $line = \App\Models\PayrollLine::create(['period_id' => $period->id, 'employee_id' => $employee->id, 'employee_code' => $employee->code, 'employee_name' => $employee->name]);
        \App\Models\AttendanceLog::create(['employee_id' => $employee->id, 'work_date' => '2026-10-05']);
        $slip = \App\Models\Payslip::create(['payroll_line_id' => $line->id, 'period_id' => $period->id, 'employee_id' => $employee->id, 'published_at' => '2026-11-01 08:00:00']);
        $q = \App\Models\PayslipQuestion::create(['payslip_id' => $slip->id, 'employee_id' => $employee->id, 'body' => 'Hỏi', 'status' => 'open']);
        $q->forceFill(['created_at' => '2026-11-10 08:00:00'])->saveQuietly();
    }

    /** Dữ liệu cho provider bảng chi lương (M6d): kỳ đã duyệt quá ngày trả lương, mỗi vòng thêm một dòng lương và dòng chi của lô nháp. */
    private function seedPayouts(\App\Models\Employee $employee): void
    {
        $this->seed(\Database\Seeders\PayoutPermissionsSeeder::class);
        \App\Models\PayrollBranchSetting::where('branch_id', $this->branch->id)->update(['pay_day' => 5]);
        $sheet = \App\Models\PayrollStaffingSheet::firstOrCreate(['branch_id' => $this->branch->id, 'period_start' => '2026-09-01'], ['status' => 'approved', 'source' => 'manual']);
        $period = \App\Models\PayrollPeriod::firstOrCreate(['branch_id' => $this->branch->id, 'period_start' => '2026-09-01'],
            ['period_end' => '2026-09-30', 'staffing_sheet_id' => $sheet->id, 'status' => 'approved']);
        $line = \App\Models\PayrollLine::create(['period_id' => $period->id, 'employee_id' => $employee->id, 'employee_code' => $employee->code, 'employee_name' => $employee->name, 'net' => 5000000]);
        $batch = \App\Models\PayrollPayoutBatch::firstOrCreate(['code' => 'CL-202609-001'], ['period_id' => $period->id, 'branch_id' => $this->branch->id, 'type' => 'bank', 'status' => 'draft']);
        \App\Models\PayrollPayoutLine::create(['batch_id' => $batch->id, 'payroll_line_id' => $line->id, 'employee_id' => $employee->id, 'amount' => 5000000,
            'bank_account' => 'ACC'.$employee->id, 'bank_account_last4' => '0000', 'active_line_key' => $line->id]);
    }

    /**
     * Dữ liệu cho 4 provider BHXH (M7): mỗi vòng thêm một C12 lệch (có nợ) ở tháng riêng, một biến động chưa báo ở tháng riêng
     * (quá ngày hạn nộp) và một nhân viên bán thời gian đủ mức lương nhưng cơ cấu để không đóng bảo hiểm.
     */
    private function seedInsurance(\App\Models\Employee $employee): void
    {
        $this->seed(\Database\Seeders\InsurancePermissionsSeeder::class);
        static $n = 0;
        $month = \Carbon\Carbon::create(2020, 1, 1)->addMonths($n++);
        \App\Models\InsuranceUnitSetting::firstOrCreate(['branch_id' => $this->branch->id], ['payment_due_day' => 5, 'pay_in_lieu_mode' => 'none']);
        \App\Models\InsuranceC12Record::create(['branch_id' => $this->branch->id, 'period_start' => $month->toDateString(), 'headcount' => 3, 'prior_balance' => -1,
            'match_status' => 'mismatched', 'mismatches' => [['field' => 'headcount', 'label' => 'Số lao động tham gia', 'c12' => 3, 'system' => 2, 'diff' => 1]]]);
        \App\Models\InsuranceChangeReport::create(['branch_id' => $this->branch->id, 'employee_id' => $employee->id, 'period_start' => $month->toDateString(), 'change_type' => 'new']);
        \App\Models\PayrollParameter::firstOrCreate(['key' => 'insurance.part_time_min_salary', 'branch_id' => null, 'effective_from' => '2025-01-01'], ['value' => 1000000, 'legal_basis' => 'Thử nghiệm']);
        $sheet = \App\Models\PayrollStaffingSheet::firstOrCreate(['branch_id' => $this->branch->id, 'period_start' => '2026-11-01'], ['status' => 'draft', 'source' => 'contracts', 'due_on' => '2026-11-05']);
        $partTime = $this->emp(['employment_type' => 'part_time']);
        \App\Models\PayrollStaffingLine::create(['sheet_id' => $sheet->id, 'employee_id' => $partTime->id, 'base_salary' => 5000000, 'insured_salary' => 5000000, 'is_insured' => false,
            'employment_type' => 'part_time', 'contract_type' => 'part_time']);
    }

    /** Dữ liệu cho provider M13: nhân viên đã nghỉ nhưng tài khoản đăng nhập vẫn mở. */
    private function seedResignedOpenAccount(): void
    {
        $user = \App\Models\User::factory()->create(['status' => 'active']);
        $this->emp(['is_active' => false, 'resigned_on' => '2026-11-10', 'user_id' => $user->id]);
    }

    /** Dữ liệu cho 2 provider hội nhập: nhân viên mới chưa có hành trình + hành trình có việc quá hạn. */
    private function seedOnboarding(): void
    {
        \App\Models\OnboardingTemplate::firstOrCreate(['code' => 'VARIETY'], ['name' => 'Mẫu variety', 'is_active' => true]);
        $this->emp(['joined_at' => '2026-11-10']);
        $hire = $this->emp(['joined_at' => '2026-11-01']);
        $onboarding = \App\Models\Onboarding::create(['employee_id' => $hire->id, 'template_name' => 'Mẫu variety', 'start_date' => '2026-11-01', 'status' => 'active', 'total_tasks' => 2]);
        foreach ([1, 2] as $i) {
            \App\Models\OnboardingTask::create(['onboarding_id' => $onboarding->id, 'phase' => 'day_one', 'title' => 'Việc '.$i, 'assignee_type' => 'hr', 'is_required' => true, 'sort_order' => $i, 'due_date' => '2026-11-05']);
        }
    }

    /** Dữ liệu cho 2 provider tài sản: NV đã nghỉ còn giữ máy + phần mềm sắp đến hạn gia hạn. */
    private function seedAssets(): void
    {
        $physical = \App\Models\AssetCategory::firstOrCreate(['name' => 'Máy tính'], ['type' => 'physical', 'is_active' => true]);
        $digital = \App\Models\AssetCategory::firstOrCreate(['name' => 'Phần mềm'], ['type' => 'digital', 'is_active' => true]);
        $gone = $this->emp(['is_active' => false, 'resigned_on' => '2026-11-10']);
        $laptop = \App\Models\Asset::create(['code' => 'VL'.$gone->id, 'name' => 'Laptop '.$gone->id, 'asset_category_id' => $physical->id, 'type' => 'physical', 'branch_id' => $this->branch->id, 'status' => 'in_use']);
        $doc = \App\Models\AssetHandoverDocument::create(['doc_no' => 'BG-V-'.$gone->id, 'kind' => 'handover', 'employee_id' => $gone->id, 'branch_id' => $this->branch->id, 'issued_on' => '2026-10-01']);
        \App\Models\AssetAssignment::create(['asset_id' => $laptop->id, 'employee_id' => $gone->id, 'assigned_on' => '2026-10-01', 'handover_document_id' => $doc->id]);
        \App\Models\Asset::create(['code' => 'VS'.$gone->id, 'name' => 'Phần mềm '.$gone->id, 'asset_category_id' => $digital->id, 'type' => 'digital', 'branch_id' => $this->branch->id,
            'status' => 'stock', 'seats' => 2, 'renewal_date' => '2026-11-20', 'renewal_cycle_months' => 12]);
    }

    private function countQueries(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $count = (new HrInboxService)->allTasks($this->admin)->count();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertGreaterThan(0, $count);

        return $queries;
    }

    public function test_dev_summary_counts_by_severity(): void
    {
        $this->expiredTaskKey();
        $summary = (new HrInboxService)->summary($this->admin);

        $this->assertSame(1, $summary['urgent']);
        $this->assertSame(0, $summary['resolved']);
        $this->assertSame(1, $summary['total']);
    }
}
