<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Giới hạn số lần thử đăng nhập, dùng chung một bộ đếm cho web và API app điện thoại.
 * Đếm theo email + IP: nhân viên cùng mạng chi nhánh không khoá lẫn nhau.
 */
class LoginThrottle
{
    private const MAX_ATTEMPTS = 5;
    private const DECAY_SECONDS = 60;

    /**
     * Gọi TRƯỚC khi kiểm tra mật khẩu để nhiều request song song không lọt qua giới hạn.
     * Lỗi trả về là 422 vì app điện thoại chỉ đọc thông báo từ mã này.
     */
    public static function hit(string $email, ?string $ip): void
    {
        $key = self::key($email, $ip);
        if (RateLimiter::hit($key, self::DECAY_SECONDS) <= self::MAX_ATTEMPTS) {
            return;
        }

        $seconds = max(1, RateLimiter::availableIn($key));

        throw ValidationException::withMessages([
            'email' => "Bạn đã thử quá nhiều lần. Vui lòng đợi {$seconds} giây rồi đăng nhập lại.",
        ]);
    }

    public static function clear(string $email, ?string $ip): void
    {
        RateLimiter::clear(self::key($email, $ip));
    }

    private static function key(string $email, ?string $ip): string
    {
        return 'login|' . sha1(Str::lower(trim($email)) . '|' . $ip);
    }
}
