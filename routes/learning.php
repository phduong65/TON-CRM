<?php

use Illuminate\Support\Facades\Route;

// Module Đào tạo nội bộ (M11) — route nội bộ (được require bên trong group 'auth' của routes/hr.php).
// Route tĩnh đặt trước route có tham số. Mỗi route PHẢI có ->middleware('can:...').
Route::middleware('auth')->group(function () {
    // M11a/M11b bổ sung route tại đây.
});
