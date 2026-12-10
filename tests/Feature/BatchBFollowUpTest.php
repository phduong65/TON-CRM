<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Điểm nhỏ còn lại của Đợt B: tự đổi email không bị đăng xuất. */
class BatchBFollowUpTest extends StaffAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->permission('manage-users');
        $this->admin->givePermissionTo('manage-users');
    }

    /** Gắn cookie phiên cố định để biết id phiên mà request sẽ dùng. */
    private function currentSession(): string
    {
        $id = str_repeat('a', 40);
        $this->withCookie(config('session.cookie'), $id);

        return $id;
    }

    private function sessionRow(User $user, string $id): void
    {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => 'x', 'last_activity' => time()]);
    }

    private function profile(array $o = []): array
    {
        return array_replace(['branch_id' => $this->branchA->id, 'team_id' => $this->teamA->id, 'reason' => 'Test'], $o);
    }

    public function test_self_email_change_via_users_keeps_current_session_and_revokes_others(): void
    {
        $sid = $this->currentSession();
        $this->sessionRow($this->admin, $sid);
        $this->sessionRow($this->admin, 'other-sess');
        $this->admin->createToken('mobile');

        $this->actingAs($this->admin)->put(route('users.update', $this->admin), ['name' => $this->admin->name, 'email' => 'admin.moi@example.test', 'role' => 'admin'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertAuthenticatedAs($this->admin);
        $this->assertSame('admin.moi@example.test', $this->admin->fresh()->email);
        $this->assertTrue(DB::table('sessions')->where('id', $sid)->exists());
        $this->assertFalse(DB::table('sessions')->where('id', 'other-sess')->exists());
        $this->assertSame(0, $this->admin->tokens()->count());
    }

    public function test_self_email_change_via_hr_profile_keeps_current_session_and_revokes_others(): void
    {
        $e = $this->emp(['user_id' => $this->admin->id]);
        $sid = $this->currentSession();
        $this->sessionRow($this->admin, $sid);
        $this->sessionRow($this->admin, 'other-sess');

        $this->actingAs($this->admin)->put(route('hr-profiles.update', $e), $this->profile(['email' => 'tu.doi@example.test']))->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($this->admin);
        $this->assertSame('tu.doi@example.test', $this->admin->fresh()->email);
        $this->assertTrue(DB::table('sessions')->where('id', $sid)->exists());
        $this->assertFalse(DB::table('sessions')->where('id', 'other-sess')->exists());
    }

    public function test_changing_someone_elses_email_revokes_all_their_sessions(): void
    {
        $user = $this->userWithRole('staff', ['status' => 'active']);
        $this->sessionRow($user, $this->currentSession());
        $this->sessionRow($user, 'other-sess');

        $this->actingAs($this->admin)->put(route('users.update', $user), ['name' => $user->name, 'email' => 'nguoi.khac@example.test', 'role' => 'staff'])->assertSessionHasNoErrors();

        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
    }
}
