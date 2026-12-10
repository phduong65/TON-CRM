<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Thông tin nhận lương (M6d): chủ tài khoản (mã hoá), chi nhánh ngân hàng, hình thức nhận lương (bank|cash). Thuộc nhóm dữ liệu nhạy cảm. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_profiles', function (Blueprint $table) {
            $table->text('bank_account_holder')->nullable();
            $table->string('bank_branch')->nullable();
            $table->string('salary_payment_method', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employee_profiles', function (Blueprint $table) {
            $table->dropColumn(['bank_account_holder', 'bank_branch', 'salary_payment_method']);
        });
    }
};
