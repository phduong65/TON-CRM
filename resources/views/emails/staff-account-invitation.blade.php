@extends('emails.layout')

@section('content')
    <h1 style="margin:0 0 16px; font-size:18px; color:#0F172A;">Tài khoản của bạn đã được tạo</h1>

    <p style="margin:0 0 16px; font-size:14px; line-height:1.6; color:#334155;">
        Xin chào <strong>{{ $recipient->name }}</strong>, bạn đã được cấp tài khoản trên hệ thống {{ config('app.name') }}
        với email đăng nhập <strong>{{ $recipient->email }}</strong>. Hãy tự đặt mật khẩu để bắt đầu sử dụng.
    </p>

    <a href="{{ $setupUrl }}"
       style="display:inline-block; background-color:#16A34A; color:#FFFFFF; text-decoration:none; font-size:14px; font-weight:600; padding:12px 24px; border-radius:10px;">
        Đặt mật khẩu
    </a>

    <p style="margin:16px 0 0; font-size:13px; line-height:1.6; color:#64748B;">
        Liên kết có hiệu lực trong {{ $expireDays }} ngày và chỉ dùng được một lần. Sau khi đặt mật khẩu, bạn đăng nhập tại
        <a href="{{ $loginUrl }}" style="color:#12296A;">{{ $loginUrl }}</a>.
        Hệ thống không bao giờ gửi mật khẩu qua email.
    </p>
@endsection
