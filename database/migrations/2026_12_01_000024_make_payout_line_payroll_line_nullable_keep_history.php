<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Giữ chi tiết kiểm toán của lô chi đã huỷ: khi dòng lương bị xoá (nhân viên rời cơ cấu lúc tính lại sau khi mở lại kỳ)
 * dòng chi vẫn còn, chỉ mất liên kết tới dòng lương (payroll_line_id = null). Dòng chi của lô huỷ có active_line_key = null nên unique index không bị ảnh hưởng.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_payout_lines', function (Blueprint $table) {
            $table->dropForeign(['payroll_line_id']);
        });
        Schema::table('payroll_payout_lines', function (Blueprint $table) {
            $table->unsignedBigInteger('payroll_line_id')->nullable()->change();
        });
        Schema::table('payroll_payout_lines', function (Blueprint $table) {
            $table->foreign('payroll_line_id')->references('id')->on('payroll_lines')->nullOnDelete();
        });
    }

    public function down(): void
    {
        DB::table('payroll_payout_lines')->whereNull('payroll_line_id')->delete();
        Schema::table('payroll_payout_lines', function (Blueprint $table) {
            $table->dropForeign(['payroll_line_id']);
        });
        Schema::table('payroll_payout_lines', function (Blueprint $table) {
            $table->unsignedBigInteger('payroll_line_id')->nullable(false)->change();
        });
        Schema::table('payroll_payout_lines', function (Blueprint $table) {
            $table->foreign('payroll_line_id')->references('id')->on('payroll_lines')->restrictOnDelete();
        });
    }
};
