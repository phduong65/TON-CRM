@extends('emails.layout')

@section('content')
    <h1 style="margin:0 0 16px; font-size:18px; color:#0F172A;">Phiếu lương tháng {{ $monthLabel }}</h1>

    <p style="margin:0 0 16px; font-size:14px; line-height:1.6; color:#334155;">
        Xin chào <strong>{{ $name }}</strong>, phiếu lương tháng {{ $monthLabel }} của bạn đã sẵn sàng.
        @if($net !== null)
            Thực lĩnh: <strong>{{ number_format($net, 0, ',', '.') }} đồng</strong>.
        @else
            Vì lý do bảo mật, email này không ghi số tiền. Hãy đăng nhập để xem chi tiết.
        @endif
    </p>

    <a href="{{ $url }}"
       style="display:inline-block; background-color:#12296A; color:#FFFFFF; text-decoration:none; font-size:14px; font-weight:600; padding:12px 24px; border-radius:10px;">
        Xem phiếu lương
    </a>
@endsection
