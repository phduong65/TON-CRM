<!DOCTYPE html>
<html lang="vi" class="{{ auth()->check() && auth()->user()->theme === 'dark' ? 'dark' : '' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Không có quyền truy cập — {{ config('app.name', 'TON-HR') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400..800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-dvh bg-[#DCEBFA]" style="font-family: 'Inter Tight', ui-sans-serif, system-ui, sans-serif;">
    @include('errors.partials.illustrated-hero', [
        'errorCode' => 403,
        'errorTitle' => 'Không có quyền truy cập',
        'errorMessage' => 'Tài khoản của bạn chưa được cấp quyền xem nội dung này. Nếu cần truy cập, hãy liên hệ quản trị viên.',
        'errorTarget' => auth()->check() ? route('dashboard') : route('login'),
        'errorButton' => auth()->check() ? 'Về bảng điều khiển' : 'Đến trang đăng nhập',
    ])
</body>
</html>
