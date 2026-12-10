<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\DetectMobileDevice::class,
            \App\Http\Middleware\PreserveListQuery::class,
            // Đổi/đặt lại mật khẩu vô hiệu mọi phiên web khác bất kể SESSION_DRIVER (so băm mật khẩu lưu trong phiên).
            \Illuminate\Session\Middleware\AuthenticateSession::class,
            // M13: đá phiên web của tài khoản bị khóa ngay request kế tiếp; ép đổi mật khẩu khi được đánh dấu.
            \App\Http\Middleware\EnsureAccountActive::class,
            \App\Http\Middleware\EnsurePasswordChanged::class,
        ]);
        // API chạy sau auth:sanctum nên gắn alias trong routes/api.php.
        $middleware->alias([
            'account.active' => \App\Http\Middleware\EnsureAccountActive::class,
            // Quyền "a|b": có một trong các quyền là qua (dùng cho tham số bảo hiểm — M7).
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            // Xác thực máy-với-máy (n8n → P-CRM): integration.auth:reviews:write
            'integration.auth' => \App\Http\Middleware\VerifyIntegrationRequest::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API tích hợp máy-với-máy: mọi lỗi (404/405/500/validation) luôn JSON dù thiếu header Accept.
        $exceptions->shouldRenderJsonWhen(fn ($request, $e) => $request->is('api/integrations/*') || $request->expectsJson());
        $exceptions->dontFlash(['identity_number', 'tax_number', 'insurance_number', 'bank_name', 'bank_account']);
    })->create();
