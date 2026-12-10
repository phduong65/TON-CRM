<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Hr\Accounts\StaffAccountService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/** Nhân viên mới đặt mật khẩu lần đầu bằng link trong email mời (broker 'invites', bảng staff_invite_tokens riêng, hạn 3 ngày). */
class AccountSetupController extends Controller
{
    private const INVALID = 'Liên kết kích hoạt không hợp lệ hoặc đã hết hạn. Hãy nhờ quản trị viên gửi lại link mời.';

    public function show(Request $request, string $token)
    {
        return view('auth.account-setup', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function store(Request $request, string $token)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8)],
        ]);

        $user = User::where('email', $request->input('email'))->first();
        if (! $user || $user->status !== 'active') {
            throw ValidationException::withMessages(['email' => self::INVALID]);
        }

        $status = Password::broker('invites')->reset(
            ['email' => $request->input('email'), 'password' => $request->input('password'),
                'password_confirmation' => $request->input('password_confirmation'), 'token' => $token],
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => $password,
                    'must_change_password' => false,
                    'password_set_at' => now(),
                ])->save();
                app(StaffAccountService::class)->revokeSessions($user);
                app(StaffAccountService::class)->purgeTokens($user->email);
                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => self::INVALID]);
        }

        return redirect()->route('login')->with('status', 'Đã đặt mật khẩu. Bạn có thể đăng nhập ngay bây giờ.');
    }
}
