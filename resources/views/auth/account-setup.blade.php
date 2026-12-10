@extends('layouts.auth')

@section('title', 'Kích hoạt tài khoản')

@section('content')
    <h1 class="text-[28px] sm:text-[30px] leading-tight font-bold text-[#111827] tracking-tight">Kích hoạt tài khoản</h1>
    <p class="mt-2 text-sm text-[#6B7280]">Đặt mật khẩu cho tài khoản của bạn. Liên kết này chỉ dùng được một lần.</p>

    <form method="POST" action="{{ route('account-setup.store', $token) }}" class="mt-6 space-y-5" novalidate>
        @csrf

        <div>
            <label for="email" class="block text-sm font-medium text-[#111827] mb-1.5">Email</label>
            <div class="relative">
                <span class="absolute inset-y-0 left-0 flex items-center pl-4 text-[#9CA3AF]"><i class="bi bi-envelope text-base"></i></span>
                <input id="email" type="email" name="email" value="{{ old('email', $email) }}"
                    class="auth-input w-full pl-11 pr-4 text-sm @error('email') has-error @enderror"
                    placeholder="ban@congty.com" required autocomplete="username">
            </div>
            @error('email')
                <p class="mt-1.5 text-xs text-[#DC2626]">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="block text-sm font-medium text-[#111827] mb-1.5">Mật khẩu mới</label>
            <div class="relative">
                <span class="absolute inset-y-0 left-0 flex items-center pl-4 text-[#9CA3AF]"><i class="bi bi-lock text-base"></i></span>
                <input id="password" type="password" name="password"
                    class="auth-input w-full pl-11 pr-4 text-sm @error('password') has-error @enderror"
                    placeholder="Tối thiểu 8 ký tự" required autofocus autocomplete="new-password">
            </div>
            @error('password')
                <p class="mt-1.5 text-xs text-[#DC2626]">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password-confirm" class="block text-sm font-medium text-[#111827] mb-1.5">Xác nhận mật khẩu</label>
            <div class="relative">
                <span class="absolute inset-y-0 left-0 flex items-center pl-4 text-[#9CA3AF]"><i class="bi bi-lock text-base"></i></span>
                <input id="password-confirm" type="password" name="password_confirmation"
                    class="auth-input w-full pl-11 pr-4 text-sm" placeholder="Nhập lại mật khẩu" required autocomplete="new-password">
            </div>
        </div>

        <button type="submit" class="auth-btn-primary w-full flex items-center justify-center gap-2 text-sm">
            <span>Đặt mật khẩu</span>
            <i class="bi bi-check-lg text-sm"></i>
        </button>
    </form>
@endsection
