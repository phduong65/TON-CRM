<?php

namespace Tests\Feature;

use App\Mail\PasswordResetMail;
use App\Mail\StaffAccountInvitationMail;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;

class AccountSetupAndPasswordResetTest extends StaffAccountTestCase
{
    /** Cấp tài khoản rồi lấy token + email từ link trong mail mời. @return array{0: User, 1: string} */
    private function invited(): array
    {
        Mail::fake();
        $e = $this->emp(['email' => 'moi@example.test']);
        $this->actingAs($this->hr)->post(route('staff-accounts.provision'), ['employee_ids' => [$e->id], 'role' => 'staff'])->assertSessionHas('success');
        $url = '';
        Mail::assertQueued(StaffAccountInvitationMail::class, function ($m) use (&$url) {
            $url = $m->setupUrl;

            return true;
        });
        auth()->forgetGuards();

        return [$e->fresh()->user, basename(parse_url($url, PHP_URL_PATH))];
    }

    public function test_invitation_link_lets_the_employee_set_a_password_once(): void
    {
        [$user, $token] = $this->invited();
        $this->assertTrue($user->must_change_password);

        $this->get(route('account-setup.show', ['token' => $token, 'email' => $user->email]))->assertOk()->assertSee('Kích hoạt tài khoản');
        $this->post(route('account-setup.store', $token), ['email' => $user->email, 'password' => 'MatKhauMoi123', 'password_confirmation' => 'MatKhauMoi123'])
            ->assertRedirect(route('login'));

        $user->refresh();
        $this->assertTrue(Hash::check('MatKhauMoi123', $user->password));
        $this->assertFalse($user->must_change_password);
        $this->assertNotNull($user->password_set_at);

        // Token đã dùng một lần
        $this->post(route('account-setup.store', $token), ['email' => $user->email, 'password' => 'KhacHan99999', 'password_confirmation' => 'KhacHan99999'])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('MatKhauMoi123', $user->fresh()->password));

        // Đăng nhập được bằng mật khẩu vừa đặt
        $this->post(route('login'), ['email' => $user->email, 'password' => 'MatKhauMoi123'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_token_or_mismatched_confirmation_fails(): void
    {
        [$user, $token] = $this->invited();
        $before = $user->password;

        $this->post(route('account-setup.store', 'sai-token'), ['email' => $user->email, 'password' => 'MatKhauMoi123', 'password_confirmation' => 'MatKhauMoi123'])->assertSessionHasErrors('email');
        $this->post(route('account-setup.store', $token), ['email' => $user->email, 'password' => 'MatKhauMoi123', 'password_confirmation' => 'lech'])->assertSessionHasErrors('password');
        $this->post(route('account-setup.store', $token), ['email' => $user->email, 'password' => 'ngan', 'password_confirmation' => 'ngan'])->assertSessionHasErrors('password');
        $this->post(route('account-setup.store', $token), ['email' => 'nguoi.khac@example.test', 'password' => 'MatKhauMoi123', 'password_confirmation' => 'MatKhauMoi123'])->assertSessionHasErrors('email');

        $this->assertSame($before, $user->fresh()->password);
        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_expired_invitation_token_fails(): void
    {
        [$user, $token] = $this->invited();

        $this->travel(73)->hours(); // hạn 3 ngày = 72 giờ

        $this->post(route('account-setup.store', $token), ['email' => $user->email, 'password' => 'MatKhauMoi123', 'password_confirmation' => 'MatKhauMoi123'])->assertSessionHasErrors('email');
        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_locked_account_cannot_complete_setup(): void
    {
        [$user, $token] = $this->invited();
        $user->update(['status' => 'inactive']);

        $this->post(route('account-setup.store', $token), ['email' => $user->email, 'password' => 'MatKhauMoi123', 'password_confirmation' => 'MatKhauMoi123'])->assertSessionHasErrors('email');
        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_setup_endpoint_is_throttled(): void
    {
        [$user, $token] = $this->invited();

        for ($i = 0; $i < 6; $i++) {
            $this->post(route('account-setup.store', 'sai-'.$i), ['email' => $user->email, 'password' => 'MatKhauMoi123', 'password_confirmation' => 'MatKhauMoi123']);
        }

        $this->post(route('account-setup.store', $token), ['email' => $user->email, 'password' => 'MatKhauMoi123', 'password_confirmation' => 'MatKhauMoi123'])->assertStatus(429);
    }

    public function test_forgot_password_sends_a_reset_link_for_active_account(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'quen@example.test', 'status' => 'active']);

        $this->post(route('password.email'), ['email' => 'quen@example.test'])->assertSessionHas('status');

        Mail::assertSent(PasswordResetMail::class, fn ($m) => $m->hasTo('quen@example.test') && str_contains($m->content()->with['resetUrl'], '/reset-password/'));
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_forgot_password_gives_the_same_neutral_message_for_unknown_and_locked_emails(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'khoa@example.test', 'status' => 'inactive']);
        User::factory()->create(['email' => 'co@example.test', 'status' => 'active']);

        $known = $this->post(route('password.email'), ['email' => 'co@example.test'])->getSession()->get('status');
        $unknown = $this->post(route('password.email'), ['email' => 'khong.co@example.test'])->getSession()->get('status');
        $locked = $this->post(route('password.email'), ['email' => 'khoa@example.test'])->getSession()->get('status');

        $this->assertNotEmpty($known);
        $this->assertSame($known, $unknown);
        $this->assertSame($known, $locked);
        Mail::assertSent(PasswordResetMail::class, 1);
    }

    public function test_forgot_password_is_throttled(): void
    {
        Mail::fake();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('password.email'), ['email' => 'a@example.test'])->assertSessionHas('status');
        }

        $this->post(route('password.email'), ['email' => 'a@example.test'])->assertStatus(429);
    }

    public function test_reset_password_really_changes_the_password(): void
    {
        $user = User::factory()->create(['email' => 'doi@example.test', 'status' => 'active', 'must_change_password' => true]);
        $oldToken = $user->createToken('mobile');
        $token = Password::broker('users')->createToken($user);

        $this->post(route('password.update'), ['token' => $token, 'email' => $user->email, 'password' => 'MatKhauMoi123', 'password_confirmation' => 'MatKhauMoi123'])
            ->assertRedirect(route('login'))->assertSessionHas('status');

        $user->refresh();
        $this->assertTrue(Hash::check('MatKhauMoi123', $user->password));
        $this->assertFalse(Hash::check('password', $user->password));
        $this->assertFalse($user->must_change_password);
        $this->assertNotNull($user->password_set_at);
        $this->assertSame(0, $user->tokens()->count(), 'token API cũ bị thu hồi');
        $this->assertNotNull($oldToken);

        // Token chỉ dùng một lần
        $this->post(route('password.update'), ['token' => $token, 'email' => $user->email, 'password' => 'KhacHan99999', 'password_confirmation' => 'KhacHan99999'])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('MatKhauMoi123', $user->fresh()->password));
    }

    public function test_reset_password_with_wrong_token_does_not_change_anything(): void
    {
        $user = User::factory()->create(['email' => 'sai@example.test', 'status' => 'active']);
        $before = $user->password;

        $this->post(route('password.update'), ['token' => 'khong-hop-le', 'email' => $user->email, 'password' => 'MatKhauMoi123', 'password_confirmation' => 'MatKhauMoi123'])->assertSessionHasErrors('email');

        $this->assertSame($before, $user->fresh()->password);
    }
}
