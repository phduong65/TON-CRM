<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

class AccountLockTest extends StaffAccountTestCase
{
    /** Nhân viên có tài khoản đang dùng, kèm token API + dòng phiên web + remember_token. */
    private function activeStaff(): Employee
    {
        $user = $this->userWithRole('staff', ['status' => 'active', 'last_login_at' => now(), 'remember_token' => 'old-remember-token']);
        $user->createToken('mobile');
        DB::table('sessions')->insert(['id' => 'sess-'.$user->id, 'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => 'x', 'last_activity' => time()]);

        return $this->emp(['user_id' => $user->id]);
    }

    private function assertRevoked(User $user): void
    {
        $user->refresh();
        $this->assertSame('inactive', $user->status);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertNotSame('old-remember-token', $user->remember_token);
    }

    public function test_hr_locks_account_and_revokes_tokens_sessions_and_remember_cookie(): void
    {
        $e = $this->activeStaff();

        $this->actingAs($this->hr)->post(route('staff-accounts.lock', $e), ['reason' => 'Vi phạm nội quy'])->assertSessionHas('success');

        $this->assertRevoked($e->user);
        $log = Activity::where('description', 'locked_staff_account')->firstOrFail();
        $this->assertSame('Vi phạm nội quy', $log->properties['reason']);
    }

    public function test_locked_user_is_logged_out_on_the_next_web_request(): void
    {
        $e = $this->activeStaff();
        $this->post(route('login'), ['email' => $e->user->email, 'password' => 'password'])->assertRedirect();
        $this->get(route('profile.show'))->assertOk();

        app(\App\Services\Hr\Accounts\StaffAccountService::class)->lock($this->hr, $e);
        auth()->forgetGuards();

        $this->get(route('profile.show'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_locked_user_gets_401_on_the_next_api_request(): void
    {
        $e = $this->activeStaff();
        $e->user->tokens()->delete();
        $plain = $e->user->createToken('mobile')->plainTextToken;

        $this->withToken($plain)->getJson('/api/me')->assertOk();

        app(\App\Services\Hr\Accounts\StaffAccountService::class)->lock($this->hr, $e);
        auth()->forgetGuards();

        $this->withToken($plain)->getJson('/api/me')->assertUnauthorized();
        $this->assertSame(0, $e->user->tokens()->count());
    }

    public function test_api_request_with_still_valid_token_of_inactive_user_is_rejected(): void
    {
        $e = $this->activeStaff();
        $e->user->tokens()->delete();
        $plain = $e->user->createToken('mobile')->plainTextToken;
        // Khóa "kiểu cũ" (chỉ đổi status, không thu hồi token) vẫn bị chặn nhờ middleware.
        $e->user->forceFill(['status' => 'inactive'])->save();

        $this->withToken($plain)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_cannot_lock_own_account(): void
    {
        $self = $this->emp(['user_id' => $this->hr->id]);

        $this->actingAs($this->hr)->post(route('staff-accounts.lock', $self))->assertSessionHas('error');

        $this->assertSame('active', $this->hr->fresh()->status);
    }

    public function test_hr_cannot_lock_an_admin_account_without_manage_users(): void
    {
        $this->permission('manage-users');
        $this->admin->givePermissionTo('manage-users');
        $adminEmployee = $this->emp(['user_id' => $this->admin->id]);

        $this->actingAs($this->hr)->post(route('staff-accounts.lock', $adminEmployee))->assertSessionHas('error');
        $this->assertSame('active', $this->admin->fresh()->status);

        $this->hr->givePermissionTo('manage-users');
        $this->actingAs($this->hr)->post(route('staff-accounts.lock', $adminEmployee))->assertSessionHas('success');
        $this->assertSame('inactive', $this->admin->fresh()->status);
    }

    public function test_unlock_restores_access_but_not_for_resigned_or_pending_accounts(): void
    {
        $e = $this->activeStaff();
        $this->actingAs($this->hr)->post(route('staff-accounts.lock', $e));

        $this->actingAs($this->hr)->post(route('staff-accounts.unlock', $e))->assertSessionHas('success');
        $this->assertSame('active', $e->user->fresh()->status);

        $this->actingAs($this->hr)->post(route('staff-accounts.lock', $e));
        $e->forceFill(['is_active' => false])->save();
        $this->actingAs($this->hr)->post(route('staff-accounts.unlock', $e))->assertSessionHas('error');
        $this->assertSame('inactive', $e->user->fresh()->status);

        $pending = $this->emp(['user_id' => User::factory()->create(['status' => 'pending'])->id]);
        $this->actingAs($this->hr)->post(route('staff-accounts.lock', $pending))->assertSessionHas('error');
        $this->actingAs($this->hr)->post(route('staff-accounts.unlock', $pending))->assertSessionHas('error');
        $this->assertSame('pending', $pending->user->fresh()->status);
    }

    public function test_locking_twice_is_harmless(): void
    {
        $e = $this->activeStaff();

        $this->actingAs($this->hr)->post(route('staff-accounts.lock', $e))->assertSessionHas('success');
        $this->actingAs($this->hr)->post(route('staff-accounts.lock', $e))->assertSessionHas('success');

        $this->assertSame(1, Activity::where('description', 'locked_staff_account')->count());
    }

    public function test_employee_without_account_cannot_be_locked(): void
    {
        $e = $this->emp();

        $this->actingAs($this->hr)->post(route('staff-accounts.lock', $e))->assertSessionHas('error');
    }

    public function test_users_toggle_status_also_revokes_sessions(): void
    {
        $this->permission('manage-users');
        $this->admin->givePermissionTo('manage-users');
        $e = $this->activeStaff();

        $this->actingAs($this->admin)->post(route('users.toggleStatus', $e->user))->assertRedirect();

        $this->assertRevoked($e->user);
    }

    public function test_resigning_an_employee_revokes_sessions(): void
    {
        $e = $this->activeStaff();

        $this->actingAs($this->hr)->post(route('hr-profiles.resign', $e), ['reason' => 'Nghỉ việc'])->assertRedirect();

        $this->assertFalse($e->fresh()->is_active);
        $this->assertRevoked($e->user);
    }

    public function test_resigned_employee_can_be_rehired_but_account_stays_locked(): void
    {
        $e = $this->activeStaff();
        $this->actingAs($this->hr)->post(route('hr-profiles.resign', $e), ['reason' => 'Nghỉ việc'])->assertRedirect();
        $this->assertFalse($e->fresh()->is_active);
        $this->assertNotNull($e->fresh()->resigned_on);

        // Trang danh sách vẫn hiển thị được (có nút "Cho đi làm lại" trong modal hồ sơ).
        $this->actingAs($this->hr)->get(route('employees.index', ['status' => '0']))->assertOk()->assertSee('Cho đi làm lại');

        $this->actingAs($this->hr)->post(route('hr-profiles.rehire', $e), ['reason' => 'Quay lại làm'])
            ->assertRedirect(route('employees.index'))
            ->assertSessionHas('success');

        $e->refresh();
        $this->assertTrue($e->is_active);
        $this->assertNull($e->resigned_on);
        // Tài khoản không tự mở khoá.
        $this->assertSame('inactive', $e->user->fresh()->status);
        $this->assertDatabaseHas('activity_log', ['description' => 'rehired_employee', 'subject_id' => $e->id]);
    }

    public function test_rehire_requires_reason_and_permission_and_is_idempotent(): void
    {
        $e = $this->activeStaff();
        $this->actingAs($this->hr)->post(route('hr-profiles.resign', $e), ['reason' => 'x'])->assertRedirect();

        $this->actingAs($this->hr)->post(route('hr-profiles.rehire', $e), [])->assertSessionHasErrors('reason');
        $this->assertFalse($e->fresh()->is_active);

        $this->actingAs(\App\Models\User::factory()->create())->post(route('hr-profiles.rehire', $e), ['reason' => 'x'])->assertForbidden();
        $this->assertFalse($e->fresh()->is_active);

        $this->actingAs($this->hr)->post(route('hr-profiles.rehire', $e), ['reason' => 'ok']);
        $this->actingAs($this->hr)->post(route('hr-profiles.rehire', $e), ['reason' => 'ok'])->assertSessionHas('warning');
        $this->assertSame(1, \Spatie\Activitylog\Models\Activity::where('description', 'rehired_employee')->count());
    }

    public function test_deleting_or_marking_an_employee_resigned_revokes_sessions(): void
    {
        $this->permission('delete-employees');
        $this->admin->givePermissionTo('delete-employees');
        $this->admin->givePermissionTo('manage-hr-all-branches');
        $soft = $this->activeStaff();
        $hard = $this->activeStaff();
        $hardUser = $hard->user;

        $this->actingAs($this->admin)->delete(route('employees.destroy', $soft))->assertRedirect();
        $this->assertRevoked($soft->user);

        $this->actingAs($this->admin)->delete(route('employees.destroy', $hard), ['_delete_type' => 'permanent'])->assertRedirect();
        $this->assertNull(User::find($hardUser->id));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $hardUser->id)->count());
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $hardUser->id)->count());
    }

    public function test_locked_account_cannot_log_in(): void
    {
        $e = $this->activeStaff();
        $this->actingAs($this->hr)->post(route('staff-accounts.lock', $e));
        auth()->forgetGuards();

        $this->post(route('login'), ['email' => $e->user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
