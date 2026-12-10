<?php

namespace App\Providers;

use App\Models\AttendanceLog;
use App\Models\Penalty;
use App\Observers\AttendanceLogObserver;
use App\Observers\PenaltyObserver;
use App\Services\Hr\Accounts\RecordLastLogin;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::defaultView('vendor.pagination.tailwind');
        Paginator::defaultSimpleView('vendor.pagination.simple-tailwind');

        // Reset trạng thái "Đã xác nhận công" khi chấm công của nhân viên bị thay đổi —
        // xem AttendanceLogObserver.
        AttendanceLog::observe(AttendanceLogObserver::class);

        // Báo phiếu phạt có hiệu lực lên Zalo qua n8n (tắt khi INTEGRATION_PENALTY_WEBHOOK_URL trống).
        Penalty::observe(PenaltyObserver::class);

        // M13: ghi lần đăng nhập cuối (cả đăng nhập form lẫn remember-cookie) — xem RecordLastLogin.
        Event::listen(Login::class, RecordLastLogin::class);

        $this->registerRateLimiters();

        // Theme / Event Engine view composer
        \Illuminate\Support\Facades\View::composer(
            ['layouts.auth', 'layouts.admin', 'mobile.layouts.admin', 'auth.login', 'dashboard.index', 'themes.partials.preview-modal'],
            \App\Http\View\Composers\ThemeViewComposer::class
        );
    }

    /** Giới hạn tần suất cổng tuyển dụng công khai (M8c): 5/giờ + 20/ngày theo IP, 3/10 phút theo (cổng, IP). */
    private function registerRateLimiters(): void
    {
        // API tích hợp máy-với-máy: 120 request/phút theo (key_id, IP); luôn trả JSON.
        RateLimiter::for('integrations', function (Request $request) {
            $tooMany = fn (Request $request, array $headers) => response()->json(['ok' => false, 'error' => 'rate_limited'], 429, $headers);

            return [
                Limit::perMinute(120)->by((string) $request->header('X-Integration-Key', '') . '|' . $request->ip())->response($tooMany),
                // Theo IP riêng: đổi/giả header X-Integration-Key không né được giới hạn.
                Limit::perMinute(300)->by('ip|' . $request->ip())->response($tooMany),
            ];
        });

        RateLimiter::for('careers-apply', function (Request $request) {
            $param = $request->route('slug') ?? $request->route('portal');
            $slug = is_scalar($param) ? (string) $param : (string) ($param?->slug ?? 'default');
            $ip = (string) $request->ip();
            $tooMany = function (Request $request, array $headers) {
                $message = 'Bạn đã gửi hồ sơ quá nhiều lần. Vui lòng thử lại sau.';
                if ($request->expectsJson()) {
                    return response()->json(['message' => $message], 429, $headers);
                }

                return response()->view('errors.429', ['message' => $message], 429, $headers);
            };

            return [
                Limit::perHour(5)->by($ip)->response($tooMany),
                Limit::perDay(20)->by($ip)->response($tooMany),
                Limit::perMinutes(10, 3)->by($slug.'|'.$ip)->response($tooMany),
            ];
        });
    }
}
