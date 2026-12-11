<?php

use Illuminate\Support\Facades\Route;

// Module Đào tạo nội bộ (M11) — route nội bộ (được require bên trong group 'auth' của routes/hr.php).
// Route tĩnh đặt trước route có tham số. Mỗi route PHẢI có ->middleware('can:...').
// QUY ƯỚC: route QUẢN TRỊ đào tạo đặt trong group ['auth', 'can:access-hr']; my-learning.* (tự học của nhân viên)
// đặt NGOÀI group đó, chỉ cần auth + permission riêng.
Route::middleware(['auth', 'can:access-hr'])->group(function () {
    // M11a/M11b bổ sung route quản trị tại đây.
});
