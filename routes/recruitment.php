<?php

use Illuminate\Support\Facades\Route;

// Module Tuyển dụng (M8) — route nội bộ (được require bên trong group 'auth' của routes/hr.php).
// Route tĩnh đặt trước route có tham số. Mỗi route PHẢI có ->middleware('can:...').
Route::middleware('auth')->group(function () {
    // M8a/M8b bổ sung route tại đây.
});
