<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tài khoản bị đánh dấu must_change_password chỉ được vào trang hồ sơ (đổi mật khẩu), đăng xuất
 * và trang đặt mật khẩu bằng link mời — mọi trang khác chuyển về form đổi mật khẩu.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->must_change_password) {
            return $next($request);
        }
        if ($request->routeIs('profile.*', 'logout', 'account-setup.*', 'keep-alive')) {
            return $next($request);
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Bạn cần đổi mật khẩu trước khi tiếp tục.'], 423);
        }

        return redirect(route('profile.show').'#password')->with('warning', 'Vui lòng đặt mật khẩu mới trước khi tiếp tục sử dụng hệ thống.');
    }
}
