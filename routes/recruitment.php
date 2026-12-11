<?php

use Illuminate\Support\Facades\Route;

// Module Tuyển dụng (M8) — route nội bộ (được require bên trong group 'auth' của routes/hr.php).
// Route tĩnh đặt trước route có tham số. Mỗi route PHẢI có ->middleware('can:...').
// QUY ƯỚC: route QUẢN TRỊ tuyển dụng đặt trong group ['auth', 'can:access-hr']; route dành cho người
// được phân công (vd chấm phỏng vấn) đặt NGOÀI group đó và tự kiểm quyền/phân công trong controller.
Route::middleware(['auth', 'can:access-hr'])->group(function () {
    // M8a/M8b bổ sung route quản trị tại đây.
});
