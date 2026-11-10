@php
    $referer = request()->headers->get('referer');
    $currentOrigin = parse_url(url('/'));
    $refererOrigin = $referer ? parse_url($referer) : false;
    $sameOrigin = is_array($refererOrigin)
        && ($refererOrigin['scheme'] ?? null) === ($currentOrigin['scheme'] ?? null)
        && ($refererOrigin['host'] ?? null) === ($currentOrigin['host'] ?? null)
        && ($refererOrigin['port'] ?? null) === ($currentOrigin['port'] ?? null);
    $backUrl = $sameOrigin ? $referer : (auth()->check() ? route('dashboard') : route('login'));
@endphp
<!DOCTYPE html>
<html lang="vi" class="{{ auth()->check() && auth()->user()->theme === 'dark' ? 'dark' : '' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="4;url={{ $backUrl }}">
    <title>Phiên làm việc đã hết hạn — {{ config('app.name', 'TON-HR') }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400..800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-dvh bg-[#DCEBFA]" style="font-family: 'Inter Tight', ui-sans-serif, system-ui, sans-serif;">
    @include('errors.partials.illustrated-hero', [
        'errorCode' => 419,
        'errorTitle' => 'Phiên làm việc đã hết hạn',
        'errorMessage' => 'Để bảo mật, hệ thống đã làm mới phiên làm việc. Thao tác vừa rồi chưa được lưu; bạn vui lòng thực hiện lại.',
        'errorTarget' => $backUrl,
        'errorButton' => 'Quay lại ngay',
        'redirectSeconds' => 4,
    ])
    <script>
        (function () {
            var el = document.getElementById('pcrm419Secs');
            var secs = 4;
            var timer = setInterval(function () {
                secs -= 1;
                if (el) el.textContent = Math.max(secs, 0);
                if (secs <= 0) clearInterval(timer);
            }, 1000);
        })();
    </script>
</body>
</html>
