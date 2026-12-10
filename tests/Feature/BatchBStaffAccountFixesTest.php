<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Hr\Accounts\StaffAccountService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Spatie\Activitylog\Models\Activity;

/** Hồi quy lỗi Reviewer Đợt B: đổi email chiếm tài khoản, khoá tự mở lại, token tách bảng, mở khoá admin, phiên web. */
class BatchBStaffAccountFixesTest extends StaffAccountTestCase
{
    private function profile(array $o = []): array
    {
        return array_replace(['branch_id' => $this->branchA->id, 'team_id' => $this->teamA->id, 'reason' => 'Test'], $o);
    }

    public function test_hr_cannot_change_email_of_privileged_account_and_nothing_changes(): void
    {
        $e = $this->manager->employee;
        $this->assertTrue($this->manager->can('approve-leave-requests') || $this->manager->can('approve-staff-requests'));
        $old = $this->manager->email;

        $this->actingAs($this->hr)->put(route('hr-profiles.update', $e), $this->profile(['email' => 'hacker@example.test']))->assertSessionHasErrors('email');

        $this->assertSame($old, $this->manager->fresh()->email);
        $this->assertNotSame('hacker@example.test', $e->fresh()->email);
    }

    public function test_user_with_manage_users_can_change_email_which_purges_tokens_and_logs(): void
    {
        $this->permission('manage-users');
        $this->hr->givePermissionTo('manage-users');
        $e = $this->manager->employee;
        $old = $this->manager->email;
        Password::broker('users')->createToken($this->manager);
        Password::broker('invites')->createToken($this->manager);
        $this->manager->createToken('mobile');

        $this->actingAs($this->hr)->put(route('hr-profiles.update', $e), $this->profile(['email' => 'moi.hop.le@example.test']))->assertSessionHasNoErrors();

        $this->assertSame('moi.hop.le@example.test', $this->manager->fresh()->email);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $old]);
        $this->assertDatabaseMissing('staff_invite_tokens', ['email' => $old]);
        $this->assertSame(0, $this->manager->tokens()->count());
        $log = Activity::where('description', 'changed_staff_account_email')->firstOrFail();
        $this->assertSame($old, $log->properties['old_email']);
        $this->assertSame('moi.hop.le@example.test', $log->properties['new_email']);
    }

    public function test_hr_can_change_email_of_plain_staff_account(): void
    {
        $user = $this->userWithRole('staff', ['status' => 'active']);
        $e = $this->emp(['user_id' => $user->id]);

        $this->actingAs($this->hr)->put(route('hr-profiles.update', $e), $this->profile(['email' => 'nv.moi@example.test']))->assertSessionHasNoErrors();

        $this->assertSame('nv.moi@example.test', $user->fresh()->email);
    }

    public function test_saving_profile_never_reopens_a_locked_or_pending_account(): void
    {
        $locked = $this->userWithRole('staff', ['status' => 'inactive']);
        $pending = $this->userWithRole('staff', ['status' => 'pending']);
        $a = $this->emp(['user_id' => $locked->id]);
        $b = $this->emp(['user_id' => $pending->id]);

        $this->actingAs($this->hr)->put(route('hr-profiles.update', $a), $this->profile(['name' => 'Đổi tên A']))->assertSessionHasNoErrors();
        $this->put(route('hr-profiles.update', $b), $this->profile(['name' => 'Đổi tên B']))->assertSessionHasNoErrors();

        $this->assertSame('inactive', $locked->fresh()->status);
        $this->assertSame('pending', $pending->fresh()->status);
        $this->assertSame('Đổi tên A', $locked->fresh()->name);
    }

    public function test_deactivating_employee_via_profile_locks_the_account(): void
    {
        $user = $this->userWithRole('staff', ['status' => 'active']);
        $e = $this->emp(['user_id' => $user->id]);

        app(\App\Services\Hr\PersonnelProfileService::class)->update($e, $this->profile(['is_active' => false]), $this->hr);

        $this->assertFalse($e->fresh()->is_active);
        $this->assertSame('inactive', $user->fresh()->status);
    }

    public function test_tokens_are_isolated_between_forgot_password_and_account_setup(): void
    {
        $user = $this->userWithRole('staff', ['status' => 'active', 'email' => 'tach@example.test']);
        $reset = Password::broker('users')->createToken($user);
        $invite = Password::broker('invites')->createToken($user);
        $pw = ['password' => 'MatKhauMoi123', 'password_confirmation' => 'MatKhauMoi123'];

        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
        $this->assertDatabaseHas('staff_invite_tokens', ['email' => $user->email]);

        $this->post(route('account-setup.store', $reset), ['email' => $user->email] + $pw)->assertSessionHasErrors('email');
        $this->post(route('password.update'), ['token' => $invite, 'email' => $user->email] + $pw)->assertSessionHasErrors('email');
        $this->assertFalse(Hash::check('MatKhauMoi123', $user->fresh()->password));

        // Đúng luồng thì dùng được; đổi mật khẩu thành công xoá cả hai token.
        $this->post(route('account-setup.store', $invite), ['email' => $user->email] + $pw)->assertRedirect(route('login'));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertDatabaseMissing('staff_invite_tokens', ['email' => $user->email]);
    }

    public function test_sending_invite_does_not_overwrite_forgot_password_token_and_vice_versa(): void
    {
        Mail::fake();
        $user = $this->userWithRole('staff', ['status' => 'active', 'email' => 'doclap@example.test']);
        $reset = Password::broker('users')->createToken($user);
        $this->assertTrue(app(StaffAccountService::class)->sendInvitation($user));

        // Link mời mới không làm mất token quên mật khẩu
        $this->post(route('password.update'), ['token' => $reset, 'email' => $user->email, 'password' => 'MatKhauMoi123', 'password_confirmation' => 'MatKhauMoi123'])->assertRedirect(route('login'));

        // Ngược lại: token quên mật khẩu mới không làm mất link mời
        $invite = Password::broker('invites')->createToken($user);
        Password::broker('users')->createToken($user);
        $this->post(route('account-setup.store', $invite), ['email' => $user->email, 'password' => 'KhacHan99999', 'password_confirmation' => 'KhacHan99999'])->assertRedirect(route('login'));
    }

    public function test_reset_token_expires_after_an_hour_while_invite_uses_separate_table(): void
    {
        $user = $this->userWithRole('staff', ['status' => 'active', 'email' => 'han@example.test']);
        $this->assertSame(4320, config('auth.passwords.invites.expire'));
        $this->assertSame(60, config('auth.passwords.users.expire'));
        $this->assertNotSame(config('auth.passwords.users.table'), config('auth.passwords.invites.table'));
        $reset = Password::broker('users')->createToken($user);
        $this->travel(2)->hours();

        $this->post(route('password.update'), ['token' => $reset, 'email' => $user->email, 'password' => 'MatKhauMoi123', 'password_confirmation' => 'MatKhauMoi123'])->assertSessionHasErrors('email');
    }

    public function test_hr_cannot_unlock_admin_account_without_manage_users(): void
    {
        $this->permission('manage-users');
        $this->admin->givePermissionTo('manage-users');
        $this->admin->update(['status' => 'inactive']);
        $adminEmployee = $this->emp(['user_id' => $this->admin->id]);

        $this->actingAs($this->hr)->post(route('staff-accounts.unlock', $adminEmployee))->assertSessionHas('error');
        $this->assertSame('inactive', $this->admin->fresh()->status);

        $this->hr->givePermissionTo('manage-users');
        $this->actingAs($this->hr)->post(route('staff-accounts.unlock', $adminEmployee))->assertSessionHas('success');
        $this->assertSame('active', $this->admin->fresh()->status);
    }

    public function test_changed_password_logs_out_other_web_sessions_regardless_of_session_driver(): void
    {
        $user = $this->userWithRole('staff', ['status' => 'active', 'password' => 'MatKhauCu12345', 'must_change_password' => false]);
        $this->post(route('login'), ['email' => $user->email, 'password' => 'MatKhauCu12345'])->assertRedirect();
        $this->get(route('dashboard'))->assertOk();
        $sessionData = session()->all();
        $this->assertArrayHasKey('password_hash_web', $sessionData);

        $user->forceFill(['password' => 'MatKhauMoi123'])->save();

        auth()->forgetGuards();
        $this->flushSession();
        $this->app['session']->driver()->flush();
        $this->withSession($sessionData)->get(route('dashboard'))->assertRedirect(route('login'));
    }
}
