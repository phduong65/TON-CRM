<?php

use App\Http\Controllers\MyPayslipsController;
use App\Http\Controllers\PayrollBranchSettingsController;
use App\Http\Controllers\PayrollComponentsController;
use App\Http\Controllers\PayrollLinesController;
use App\Http\Controllers\PayrollParametersController;
use App\Http\Controllers\PayrollPeriodsController;
use App\Http\Controllers\PayoutLinesController;
use App\Http\Controllers\PayoutsController;
use App\Http\Controllers\PayslipsController;
use App\Http\Controllers\PayrollSettingsController;
use App\Http\Controllers\PayrollStaffingController;
use App\Http\Controllers\PayrollStaffingLinesController;
use Illuminate\Support\Facades\Route;

// Module Lương — M6a: Thiết lập tính lương
Route::middleware(['auth', 'can:access-hr'])->group(function () {
    Route::get('/payroll-settings', [PayrollSettingsController::class, 'index'])->name('payroll-settings.index')->middleware('can:view-payroll-settings');

    Route::post('/payroll-components', [PayrollComponentsController::class, 'store'])->name('payroll-components.store')->middleware('can:edit-payroll-settings');
    Route::put('/payroll-components/{component}', [PayrollComponentsController::class, 'update'])->name('payroll-components.update')->middleware('can:edit-payroll-settings');
    Route::delete('/payroll-components/{component}', [PayrollComponentsController::class, 'destroy'])->name('payroll-components.destroy')->middleware('can:edit-payroll-settings');

    // Tham số nhóm insurance.* cũng cho phép quyền edit-insurance-settings (M7). Middleware chỉ cho qua khi có MỘT trong hai quyền;
    // PayrollParameterRequest / controller kiểm tiếp: người chỉ có edit-insurance-settings không được đụng khoá ngoài insurance.*.
    Route::post('/payroll-parameters', [PayrollParametersController::class, 'store'])->name('payroll-parameters.store')->middleware('permission:edit-payroll-settings|edit-insurance-settings');
    Route::put('/payroll-parameters/{parameter}', [PayrollParametersController::class, 'update'])->name('payroll-parameters.update')->middleware('permission:edit-payroll-settings|edit-insurance-settings');
    Route::delete('/payroll-parameters/{parameter}', [PayrollParametersController::class, 'destroy'])->name('payroll-parameters.destroy')->middleware('permission:edit-payroll-settings|edit-insurance-settings');
    Route::post('/payroll-parameters/{parameter}/verify', [PayrollParametersController::class, 'verify'])->name('payroll-parameters.verify')->middleware('can:verify-payroll-parameters');
    Route::post('/payroll-parameters/{parameter}/unverify', [PayrollParametersController::class, 'unverify'])->name('payroll-parameters.unverify')->middleware('can:verify-payroll-parameters');

    Route::put('/payroll-branch-settings/{branch}', [PayrollBranchSettingsController::class, 'update'])->name('payroll-branch-settings.update')->middleware('can:edit-payroll-settings');

    // Module Lương — M6b: Cơ cấu nhân sự tháng (bảng lương dự kiến)
    Route::get('/payroll-staffing', [PayrollStaffingController::class, 'index'])->name('payroll-staffing.index')->middleware('can:view-payroll-staffing');
    Route::post('/payroll-staffing', [PayrollStaffingController::class, 'store'])->name('payroll-staffing.store')->middleware('can:edit-payroll-staffing');
    Route::put('/payroll-staffing-lines/{line}', [PayrollStaffingLinesController::class, 'update'])->name('payroll-staffing-lines.update')->middleware('can:edit-payroll-staffing');
    Route::delete('/payroll-staffing-lines/{line}', [PayrollStaffingLinesController::class, 'destroy'])->name('payroll-staffing-lines.destroy')->middleware('can:edit-payroll-staffing');
    Route::get('/payroll-staffing/{sheet}', [PayrollStaffingController::class, 'show'])->name('payroll-staffing.show')->middleware('can:view-payroll-staffing');
    Route::post('/payroll-staffing/{sheet}/sync', [PayrollStaffingController::class, 'sync'])->name('payroll-staffing.sync')->middleware('can:edit-payroll-staffing');
    Route::post('/payroll-staffing/{sheet}/approve', [PayrollStaffingController::class, 'approve'])->name('payroll-staffing.approve')->middleware('can:approve-payroll-staffing');
    Route::post('/payroll-staffing/{sheet}/reopen', [PayrollStaffingController::class, 'reopen'])->name('payroll-staffing.reopen')->middleware('can:approve-payroll-staffing');
    Route::get('/payroll-staffing/{sheet}/export', [PayrollStaffingController::class, 'export'])->name('payroll-staffing.export')->middleware('can:export-payroll');
    Route::post('/payroll-staffing/{sheet}/lines', [PayrollStaffingLinesController::class, 'store'])->name('payroll-staffing-lines.store')->middleware('can:edit-payroll-staffing');
    Route::delete('/payroll-staffing/{sheet}', [PayrollStaffingController::class, 'destroy'])->name('payroll-staffing.destroy')->middleware('can:edit-payroll-staffing');
});

// Module Lương — M6c: Bảng lương và Phiếu lương
Route::middleware(['auth', 'can:access-hr'])->group(function () {
    Route::get('/payroll', [PayrollPeriodsController::class, 'index'])->name('payroll.index')->middleware('can:view-payroll');
    Route::post('/payroll', [PayrollPeriodsController::class, 'store'])->name('payroll.store')->middleware('can:calculate-payroll');
    Route::get('/payroll/{period}', [PayrollPeriodsController::class, 'show'])->name('payroll.show')->middleware('can:view-payroll');
    Route::delete('/payroll/{period}', [PayrollPeriodsController::class, 'destroy'])->name('payroll.destroy')->middleware('can:calculate-payroll');
    Route::post('/payroll/{period}/calculate', [PayrollPeriodsController::class, 'calculate'])->name('payroll.calculate')->middleware('can:calculate-payroll');
    Route::get('/payroll/{period}/reconcile', [PayrollPeriodsController::class, 'reconcile'])->name('payroll.reconcile')->middleware('can:view-payroll');
    Route::get('/payroll/{period}/import-template', [PayrollPeriodsController::class, 'importTemplate'])->name('payroll.import-template')->middleware('can:calculate-payroll');
    Route::post('/payroll/{period}/import', [PayrollPeriodsController::class, 'import'])->name('payroll.import')->middleware('can:calculate-payroll');
    Route::post('/payroll/{period}/lock', [PayrollPeriodsController::class, 'lock'])->name('payroll.lock')->middleware('can:lock-payroll');
    Route::post('/payroll/{period}/approve', [PayrollPeriodsController::class, 'approve'])->name('payroll.approve')->middleware('can:approve-payroll');
    Route::post('/payroll/{period}/reopen', [PayrollPeriodsController::class, 'reopen'])->name('payroll.reopen')->middleware('can:reopen-payroll');
    Route::get('/payroll/{period}/export', [PayrollPeriodsController::class, 'export'])->name('payroll.export')->middleware('can:export-payroll');
    Route::get('/payroll/{period}/print', [PayrollPeriodsController::class, 'print'])->name('payroll.print')->middleware('can:view-payroll');

    Route::get('/payroll-lines/{line}', [PayrollLinesController::class, 'show'])->name('payroll-lines.show')->middleware('can:view-payroll');
    Route::put('/payroll-lines/{line}/items/{code}', [PayrollLinesController::class, 'updateItem'])->name('payroll-lines.items.update')->middleware('can:calculate-payroll');
    Route::put('/payroll-lines/{line}/overrides', [PayrollLinesController::class, 'overrideField'])->name('payroll-lines.overrides.update')->middleware('can:calculate-payroll');
    Route::delete('/payroll-lines/{line}/overrides/{field}', [PayrollLinesController::class, 'clearOverride'])->name('payroll-lines.overrides.destroy')->middleware('can:calculate-payroll');

    Route::get('/payslips', [PayslipsController::class, 'index'])->name('payslips.index')->middleware('can:send-payslips');
    Route::post('/payroll/{period}/payslips/publish', [PayslipsController::class, 'publish'])->name('payslips.publish')->middleware('can:send-payslips');
    Route::post('/payroll/{period}/payslips/email', [PayslipsController::class, 'email'])->name('payslips.email')->middleware('can:send-payslips');
    Route::get('/payroll/{period}/payslips/print', [PayslipsController::class, 'printPeriod'])->name('payslips.print-period')->middleware('can:send-payslips');
    Route::get('/payslips/{payslip}', [PayslipsController::class, 'show'])->name('payslips.show')->middleware('can:view-payroll');
    Route::post('/payslip-questions/{question}/answer', [PayslipsController::class, 'answer'])->name('payslip-questions.answer')->middleware('can:send-payslips');

});

// Module Lương — M6d: Bảng chi lương (route tĩnh trước route có tham số)
Route::middleware(['auth', 'can:access-hr'])->group(function () {
    Route::get('/payouts', [PayoutsController::class, 'index'])->name('payouts.index')->middleware('can:view-payouts');
    Route::post('/payouts', [PayoutsController::class, 'store'])->name('payouts.store')->middleware('can:create-payouts');
    Route::get('/payouts/{batch}', [PayoutsController::class, 'show'])->name('payouts.show')->middleware('can:view-payouts');
    // Xuất file chứa số tài khoản: ngoài export-payouts còn phải có view-sensitive-employee-data (kiểm trong controller).
    // POST (không phải GET): xuất file đổi trạng thái lô và ghi log nên cần CSRF.
    Route::post('/payouts/{batch}/export', [PayoutsController::class, 'export'])->name('payouts.export')->middleware(['can:export-payouts', 'throttle:30,1']);
    Route::post('/payouts/{batch}/reveal', [PayoutsController::class, 'reveal'])->name('payouts.reveal')->middleware(['can:view-payouts', 'throttle:30,1']);
    Route::get('/payouts/{batch}/print', [PayoutsController::class, 'print'])->name('payouts.print')->middleware('can:view-payouts');
    Route::post('/payouts/{batch}/mark-paid', [PayoutsController::class, 'markPaid'])->name('payouts.mark-paid')->middleware('can:create-payouts');
    Route::post('/payouts/{batch}/void', [PayoutsController::class, 'void'])->name('payouts.void')->middleware('can:create-payouts');
    Route::put('/payout-lines/{line}/received', [PayoutLinesController::class, 'received'])->name('payout-lines.received')->middleware('can:create-payouts');
});

// Phiếu lương cá nhân: mở cho mọi nhân viên (chỉ cần view-own-payslip), KHÔNG gắn access-hr.
Route::middleware('auth')->group(function () {
    Route::get('/my-payslips', [MyPayslipsController::class, 'index'])->name('my-payslips.index')->middleware('can:view-own-payslip');
    Route::get('/my-payslips/{payslip}', [MyPayslipsController::class, 'show'])->name('my-payslips.show')->middleware('can:view-own-payslip');
    Route::get('/my-payslips/{payslip}/print', [MyPayslipsController::class, 'print'])->name('my-payslips.print')->middleware('can:view-own-payslip');
    Route::post('/my-payslips/{payslip}/questions', [MyPayslipsController::class, 'ask'])->name('my-payslips.ask')->middleware('can:view-own-payslip');
});
