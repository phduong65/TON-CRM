@extends('emails.layout')

@section('content')
    <h1 style="margin:0 0 16px; font-size:18px; color:#0F172A;">Đặt lại mật khẩu</h1>

    <p style="margin:0 0 16px; font-size:14px; line-height:1.6; color:#334155;">
        Xin chào <strong>{{ $recipient->name }}</strong>, chúng tôi nhận được yêu cầu đặt lại mật khẩu cho tài khoản của bạn.
        Liên kết bên dưới có hiệu lực trong {{ $expireMinutes }} phút.
    </p>

    <a href="{{ $resetUrl }}"
       style="display:inline-block; background-color:#12296A; color:#FFFFFF; text-decoration:none; font-size:14px; font-weight:600; padding:12px 24px; border-radius:10px;">
        Đặt lại mật khẩu
    </a>

    <p style="margin:16px 0 0; font-size:13px; line-height:1.6; color:#64748B;">
        Nếu bạn không yêu cầu, hãy bỏ qua email này — mật khẩu hiện tại của bạn vẫn giữ nguyên.
    </p>
@endsection
