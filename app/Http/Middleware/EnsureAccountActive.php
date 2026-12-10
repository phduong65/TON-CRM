<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tài khoản đang đăng nhập mà không còn status=active (bị khóa, nhân viên nghỉ việc...) bị đá ra ngay
 * ở request kế tiếp — không chờ phiên hết hạn. Web: đăng xuất + huỷ session; API: xoá token hiện tại.
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? Auth::guard('web')->user();
        // status null = model dựng trong bộ nhớ (chưa nạp từ DB, cột mặc định 'active') — không coi là bị khóa.
        if (! $user || $user->status === null || $user->status === 'active') {
            return $next($request);
        }

        $message = $user->status === 'pending'
            ? 'Tài khoản của bạn đang chờ quản trị viên duyệt.'
            : 'Tài khoản của bạn đã bị khóa. Vui lòng liên hệ quản trị viên.';

        $token = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        if ($request->is('api/*') || $request->routeIs('api.*') || $request->bearerToken()) {
            return response()->json(['message' => $message], 401);
        }

        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 401);
        }

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
