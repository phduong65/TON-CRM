<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AccountSetupController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\ResetPasswordController;

// Login
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('login', [LoginController::class, 'login']);
    Route::get('register', [RegisterController::class, 'showRegistrationForm'])->name('register');
    Route::post('register', [RegisterController::class, 'register']);

    // Password Reset
    Route::get('forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])
        ->name('password.request');
    Route::post('forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])
        ->name('password.email')->middleware('throttle:5,1');
    Route::get('reset-password/{token}', [ResetPasswordController::class, 'showResetForm'])
        ->name('password.reset');
    Route::post('reset-password', [ResetPasswordController::class, 'reset'])
        ->name('password.update')->middleware('throttle:6,1');
});

// Nhân viên mới đặt mật khẩu bằng link trong email mời (M13) — không bắt buộc là khách để link vẫn dùng được khi đang đăng nhập máy khác.
Route::get('account-setup/{token}', [AccountSetupController::class, 'show'])->name('account-setup.show');
Route::post('account-setup/{token}', [AccountSetupController::class, 'store'])->name('account-setup.store')->middleware('throttle:6,1');

// Logout
Route::post('logout', [LoginController::class, 'logout'])->name('logout');

// Nằm ngoài nhóm guest vì admin đang đăng nhập cũng xem thử được trang đăng nhập theo theme.
Route::get('login/weather', [LoginController::class, 'weather'])->middleware('throttle:30,1')->name('login.weather');
