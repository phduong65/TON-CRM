<?php

use App\Http\Controllers\InsuranceC12Controller;
use App\Http\Controllers\InsuranceChangesController;
use App\Http\Controllers\InsuranceController;
use App\Http\Controllers\InsuranceSettingsController;
use Illuminate\Support\Facades\Route;

// Module Lương — M7: Bảo hiểm xã hội (route tĩnh trước route có tham số)
Route::middleware(['auth', 'can:access-hr'])->group(function () {
    Route::get('/insurance', [InsuranceController::class, 'index'])->name('insurance.index')->middleware('can:view-insurance');
    Route::get('/insurance/export', [InsuranceController::class, 'export'])->name('insurance.export')->middleware('can:export-insurance');

    Route::post('/insurance/changes/{change}/report', [InsuranceChangesController::class, 'report'])->name('insurance.changes.report')->middleware('can:manage-insurance');

    Route::get('/insurance/c12', [InsuranceC12Controller::class, 'index'])->name('insurance.c12.index')->middleware('can:view-insurance');
    Route::post('/insurance/c12', [InsuranceC12Controller::class, 'store'])->name('insurance.c12.store')->middleware('can:upload-c12');
    Route::put('/insurance/c12/{record}', [InsuranceC12Controller::class, 'update'])->name('insurance.c12.update')->middleware('can:upload-c12');
    Route::get('/insurance/c12/{record}/download', [InsuranceC12Controller::class, 'download'])->name('insurance.c12.download')->middleware('can:view-insurance');

    // Xem cần view-insurance; sửa thông tin đơn vị cần edit-insurance-settings (kiểm thêm theo chi nhánh trong Form Request).
    Route::get('/insurance/settings', [InsuranceSettingsController::class, 'index'])->name('insurance.settings.index')->middleware('can:view-insurance');
    Route::put('/insurance/settings/{branch}', [InsuranceSettingsController::class, 'updateUnit'])->name('insurance.settings.update')->middleware('can:edit-insurance-settings');
});
