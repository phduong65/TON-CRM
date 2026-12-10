<?php

namespace App\Services\Hr\Accounts;

use App\Models\User;
use Illuminate\Auth\Events\Login;

/**
 * Ghi last_login_at khi có sự kiện Login (đăng nhập form, và cả đăng nhập lại bằng remember-cookie
 * vì Laravel cũng phát Login ở đó). Không ghi khi admin "đăng nhập hộ" (impersonate).
 */
class RecordLastLogin
{
    public function handle(Login $event): void
    {
        $user = $event->user;
        if (! $user instanceof User || ! $user->exists) {
            return;
        }
        if ($user->status !== null && $user->status !== 'active') {
            return; // đăng nhập bị từ chối ngay sau đó (LoginController) — không ghi nhận
        }
        $request = request();
        if ($request && $request->routeIs('impersonate.*', 'users.impersonate')) {
            return;
        }
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
    }
}
