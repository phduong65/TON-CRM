<?php

use Illuminate\Support\Facades\Route;

// Cổng tuyển dụng CÔNG KHAI (M8c) — KHÔNG đặt trong group 'auth'; chỉ dùng middleware nhóm 'web'
// (được áp dụng sẵn khi file này được require từ routes/web.php).
// Nộp hồ sơ phải gắn ->middleware('throttle:careers-apply') (limiter đăng ký trong AppServiceProvider).
// M8c bổ sung route tại đây.
