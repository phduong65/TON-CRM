<?php

namespace Tests\Feature;

use App\Mail\StaffAccountInvitationMail;
use App\Models\Onboarding;
use App\Models\OnboardingTask;
use App\Models\User;
use App\Services\Hr\Accounts\StaffAccountService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;

class StaffAccountProvisionTest extends StaffAccountTestCase
{
    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('staff-accounts.index'))->assertRedirect(route('login'));
        $this->post(route('staff-accounts.provision'), [])->assertRedirect(route('login'));
    }

    public function test_user_without_permission_gets_403(): void
    {
        $e = $this->emp(['email' => 'x@example.test']);

        $this->actingAs($this->manager)->get(route('staff-accounts.index'))->assertForbidden();
        $this->actingAs($this->manager)->post(route('staff-accounts.provision'), ['employee_ids' => [$e->id], 'role' => 'staff'])->assertForbidden();
        $this->actingAs($this->manager)->post(route('staff-accounts.invite', $e))->assertForbidden();
        $this->actingAs($this->manager)->post(route('staff-accounts.lock', $e))->assertForbidden();
        $this->actingAs($this->manager)->post(route('staff-accounts.unlock', $e))->assertForbidden();
        $this->assertNull($e->fresh()->user_id);
    }

    public function test_hr_provisions_accounts_and_invitation_mail_is_queued(): void
    {
        Mail::fake();
        $a = $this->emp(['email' => 'An.Nguyen@Example.test']);
        $b = $this->emp(['email' => 'binh@example.test']);

        $this->actingAs($this->hr)->post(route('staff-accounts.provision'), ['employee_ids' => [$a->id, $b->id], 'role' => 'staff', '_modal' => 'provision-accounts'])
            ->assertRedirect(route('staff-accounts.index'))->assertSessionHas('success');

        $user = User::where('email', 'an.nguyen@example.test')->firstOrFail();
        $this->assertSame($user->id, $a->fresh()->user_id);
        $this->assertTrue($user->hasRole('staff'));
        $this->assertSame('active', $user->status);
        $this->assertTrue($user->must_change_password);
        $this->assertNull($user->password_set_at);
        $this->assertSame($this->hr->id, (int) $user->provisioned_by);
        $this->assertNotNull($user->provisioned_at);
        $this->assertNotNull($user->invited_at);
        $this->assertNotSame('', $user->password);
        $this->assertFalse(Hash::check('password', $user->password));
        $this->assertSame(1, Activity::where('description', 'provisioned_staff_account')->where('subject_id', $a->id)->count());

        Mail::assertQueued(StaffAccountInvitationMail::class, 2);
        Mail::assertQueued(StaffAccountInvitationMail::class, fn ($m) => $m->hasTo('an.nguyen@example.test') && str_contains($m->setupUrl, '/account-setup/'));
        // Email mời không chứa mật khẩu dạng chữ.
        $rendered = (new StaffAccountInvitationMail($user, 'https://example.test/account-setup/abc', 3))->render();
        $this->assertStringContainsString('https://example.test/account-setup/abc', $rendered);
        $this->assertStringNotContainsString('Mật khẩu:', $rendered);
    }

    public function test_team_leader_role_is_allowed_and_higher_roles_are_rejected(): void
    {
        Mail::fake();
        $a = $this->emp();
        $b = $this->emp();

        $this->actingAs($this->hr)->post(route('staff-accounts.provision'), ['employee_ids' => [$a->id], 'role' => 'team_leader'])->assertSessionHas('success');
        $this->assertTrue($a->fresh()->user->hasRole('team_leader'));

        foreach (['admin', 'manager', 'hr', 'director'] as $role) {
            $this->actingAs($this->hr)->post(route('staff-accounts.provision'), ['employee_ids' => [$b->id], 'role' => $role])->assertSessionHasErrors('role');
        }
        $this->assertNull($b->fresh()->user_id);
        $this->assertSame(1, User::whereNotNull('provisioned_at')->count());
    }

    public function test_service_rejects_role_outside_whitelist(): void
    {
        $this->expectException(\App\Services\Hr\Accounts\AccountActionException::class);

        app(StaffAccountService::class)->provision($this->hr, collect([$this->emp()]), 'admin');
    }

    public function test_skips_existing_accounts_missing_and_duplicate_emails_with_reasons(): void
    {
        Mail::fake();
        $has = $this->emp(['user_id' => $this->userWithRole('staff')->id]);
        $noMail = $this->emp(['email' => null]);
        User::factory()->create(['email' => 'trung@example.test']);
        $dup = $this->emp(['email' => 'TRUNG@example.test']);
        $resigned = $this->emp(['is_active' => false]);
        $ok = $this->emp(['email' => 'ok@example.test']);

        $response = $this->actingAs($this->hr)->post(route('staff-accounts.provision'), ['employee_ids' => [$has->id, $noMail->id, $dup->id, $resigned->id, $ok->id], 'role' => 'staff']);

        $response->assertSessionHas('warning');
        $warning = session('warning');
        $this->assertStringContainsString('Đã cấp 1 tài khoản', $warning);
        $this->assertStringContainsString('Đã có tài khoản', $warning);
        $this->assertStringContainsString('Thiếu email', $warning);
        $this->assertStringContainsString('Email đã được dùng', $warning);
        $this->assertStringContainsString('nghỉ việc', $warning);
        $this->assertNotNull($ok->fresh()->user_id);
        $this->assertNull($noMail->fresh()->user_id);
        $this->assertNull($dup->fresh()->user_id);
        $this->assertNull($resigned->fresh()->user_id);
        Mail::assertQueued(StaffAccountInvitationMail::class, 1);
    }

    public function test_rerun_does_not_create_more_accounts(): void
    {
        Mail::fake();
        $e = $this->emp();
        $payload = ['employee_ids' => [$e->id], 'role' => 'staff'];

        $this->actingAs($this->hr)->post(route('staff-accounts.provision'), $payload)->assertSessionHas('success');
        $userId = $e->fresh()->user_id;
        $count = User::count();
        $this->actingAs($this->hr)->post(route('staff-accounts.provision'), $payload)->assertSessionHas('error');

        $this->assertSame($count, User::count());
        $this->assertSame($userId, $e->fresh()->user_id);
        Mail::assertQueued(StaffAccountInvitationMail::class, 1);
    }

    public function test_employee_outside_scope_is_forbidden_and_nothing_is_created(): void
    {
        Mail::fake();
        $other = $this->outsider();
        $scoped = $this->userWithRole('manager');
        $scoped->givePermissionTo('provision-staff-accounts');
        $this->grantHrAccess($scoped);
        $this->emp(['user_id' => $scoped->id]);
        $inside = $this->emp();

        $this->actingAs($scoped)->post(route('staff-accounts.provision'), ['employee_ids' => [$inside->id, $other->id], 'role' => 'staff'])->assertForbidden();
        $this->assertNull($inside->fresh()->user_id);
        $this->assertNull($other->fresh()->user_id);

        $this->actingAs($scoped)->post(route('staff-accounts.provision'), ['employee_ids' => [$inside->id], 'role' => 'staff'])->assertSessionHas('success');
        $this->actingAs($scoped)->post(route('staff-accounts.lock', $other))->assertForbidden();
    }

    public function test_batch_is_limited_to_100_employees(): void
    {
        $ids = range(1, 101);

        $this->actingAs($this->hr)->post(route('staff-accounts.provision'), ['employee_ids' => $ids, 'role' => 'staff'])->assertSessionHasErrors('employee_ids');
    }

    public function test_provisioning_fills_self_assigned_onboarding_tasks(): void
    {
        Mail::fake();
        $e = $this->emp();
        $onboarding = Onboarding::create(['employee_id' => $e->id, 'template_name' => 'Mẫu', 'start_date' => '2026-11-18', 'status' => 'active', 'total_tasks' => 1]);
        $task = OnboardingTask::create(['onboarding_id' => $onboarding->id, 'phase' => 'day_one', 'title' => 'Tự đọc nội quy', 'assignee_type' => 'self', 'is_required' => true, 'sort_order' => 1, 'due_date' => '2026-11-20']);

        $this->actingAs($this->hr)->post(route('staff-accounts.provision'), ['employee_ids' => [$e->id], 'role' => 'staff']);

        $this->assertSame($e->fresh()->user_id, $task->fresh()->assignee_user_id);
    }

    public function test_status_of_covers_every_state(): void
    {
        $service = app(StaffAccountService::class);
        $none = $this->emp();
        $invited = $this->emp(['user_id' => User::factory()->create(['must_change_password' => true, 'status' => 'active'])->id]);
        $never = $this->emp(['user_id' => User::factory()->create(['status' => 'active'])->id]);
        $active = $this->emp(['user_id' => User::factory()->create(['status' => 'active', 'last_login_at' => now()])->id]);
        $locked = $this->emp(['user_id' => User::factory()->create(['status' => 'inactive'])->id]);
        $pending = $this->emp(['user_id' => User::factory()->create(['status' => 'pending'])->id]);
        $resigned = $this->emp(['is_active' => false, 'user_id' => User::factory()->create(['status' => 'active'])->id]);

        $expected = ['none' => $none, 'invited' => $invited, 'never' => $never, 'active' => $active, 'locked' => $locked, 'pending' => $pending, 'resigned_open' => $resigned];
        foreach ($expected as $state => $employee) {
            $this->assertSame($state, $service->statusOf($employee->fresh('user')), $state);
        }

        // Cùng kết quả khi lọc/đếm bằng SQL trên trang danh sách.
        $this->actingAs($this->hr)->get(route('staff-accounts.index'))->assertOk()->assertViewHas('counts', function ($counts) {
            return (int) ($counts['resigned_open'] ?? 0) === 1 && (int) ($counts['locked'] ?? 0) === 1 && (int) ($counts['invited'] ?? 0) === 1
                && (int) ($counts['pending'] ?? 0) === 1 && (int) ($counts['active'] ?? 0) === 1;
        });
        foreach (array_keys($expected) as $state) {
            $ids = $this->actingAs($this->hr)->get(route('staff-accounts.index', ['status' => $state]))->assertOk()->viewData('employees')->pluck('id');
            $this->assertTrue($ids->contains($expected[$state]->id), "lọc {$state}");
            $this->assertCount(1, $ids->intersect(collect($expected)->pluck('id')), "chỉ có nhân viên đúng trạng thái {$state}");
        }
    }

    public function test_index_search_filters_by_name_code_or_email(): void
    {
        $this->emp(['name' => 'Lê Thị Hoa', 'code' => 'ZZ01', 'email' => 'hoa@example.test']);
        $this->emp(['name' => 'Phạm Văn Nam', 'code' => 'ZZ02', 'email' => 'nam@example.test']);

        $names = $this->actingAs($this->hr)->get(route('staff-accounts.index', ['search' => 'ZZ02']))->assertOk()->viewData('employees')->pluck('name');

        $this->assertSame(['Phạm Văn Nam'], $names->all());
    }

    public function test_resend_invitation_only_for_pending_activation_accounts(): void
    {
        Mail::fake();
        $e = $this->emp();
        $this->actingAs($this->hr)->post(route('staff-accounts.provision'), ['employee_ids' => [$e->id], 'role' => 'staff']);
        $e = $e->fresh();

        $this->actingAs($this->hr)->post(route('staff-accounts.invite', $e))->assertSessionHas('success');
        Mail::assertQueued(StaffAccountInvitationMail::class, 2);

        $e->user->forceFill(['must_change_password' => false, 'password_set_at' => now(), 'last_login_at' => now()])->save();
        $this->actingAs($this->hr)->post(route('staff-accounts.invite', $e))->assertSessionHas('error');
        Mail::assertQueued(StaffAccountInvitationMail::class, 2);
    }
}

