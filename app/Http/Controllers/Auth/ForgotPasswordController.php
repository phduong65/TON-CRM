<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class ForgotPasswordController extends Controller
{
    public function showLinkRequestForm()
    {
        return view('auth.passwords.email');
    }

    public function sendResetLinkEmail(Request $request)
    {
        $validated = $request->validate(['email' => 'required|email']);

        // Chỉ gửi cho tài khoản đang hoạt động; mọi trường hợp đều trả cùng một thông báo
        // trung tính để không lộ email nào có trong hệ thống.
        $user = User::where('email', $validated['email'])->first();
        if ($user && $user->status === 'active') {
            Password::broker('users')->sendResetLink(['email' => $user->email]);
        }

        return back()->with('status', 'Nếu email tồn tại trong hệ thống, bạn sẽ nhận được link đặt lại mật khẩu.');
    }
}
