<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;

class LastLoginTest extends StaffAccountTestCase
{
    public function test_web_login_records_last_login_at(): void
    {
        $user = $this->userWithRole('staff', ['status' => 'active']);
        $this->assertNull($user->last_login_at);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect();

        $this->assertSame('2026-11-18 09:00:00', $user->fresh()->last_login_at->format('Y-m-d H:i:s'));
    }

    public function test_remember_cookie_login_records_last_login_at(): void
    {
        $user = $this->userWithRole('staff', ['status' => 'active']);
        $response = $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_'));
        $this->assertNotNull($cookie, 'đăng nhập luôn tạo remember-cookie');

        // Trình duyệt mới: mất session, chỉ còn remember-cookie, và lần đăng nhập gần nhất cũ hơn.
        $user->forceFill(['last_login_at' => null])->saveQuietly();
        Auth::forgetGuards();
        $this->flushSession();
        Carbon::setTestNow('2026-11-19 10:30:00');

        $this->call('GET', route('profile.show'), [], [$cookie->getName() => $cookie->getValue()])->assertOk();

        $this->assertSame('2026-11-19 10:30:00', $user->fresh()->last_login_at->format('Y-m-d H:i:s'));
    }

    public function test_login_event_for_active_user_is_recorded_but_rejected_logins_are_not(): void
    {
        $active = $this->userWithRole('staff', ['status' => 'active']);
        $locked = $this->userWithRole('staff', ['status' => 'inactive']);

        event(new Login('web', $active, false));
        $this->post(route('login'), ['email' => $locked->email, 'password' => 'password'])->assertSessionHasErrors('email');

        $this->assertNotNull($active->fresh()->last_login_at);
        $this->assertNull($locked->fresh()->last_login_at);
    }

    public function test_api_login_records_last_login_at(): void
    {
        $user = $this->userWithRole('staff', ['status' => 'active']);

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->assertJsonStructure(['token']);

        $this->assertSame('2026-11-18 09:00:00', $user->fresh()->last_login_at->format('Y-m-d H:i:s'));
    }

    public function test_api_login_of_locked_account_is_not_recorded(): void
    {
        $user = $this->userWithRole('staff', ['status' => 'inactive']);

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(422);

        $this->assertNull($user->fresh()->last_login_at);
    }
}
