<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Giữ lịch sử phiếu lương: khi dòng lương bị xoá (nhân viên rời cơ cấu lúc tính lại) phiếu, câu hỏi và trả lời vẫn còn,
 * chỉ mất liên kết tới dòng (payroll_line_id = null) thay vì bị xoá theo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payslips', function (Blueprint $table) {
            $table->dropForeign(['payroll_line_id']);
        });
        Schema::table('payslips', function (Blueprint $table) {
            $table->unsignedBigInteger('payroll_line_id')->nullable()->change();
        });
        Schema::table('payslips', function (Blueprint $table) {
            $table->foreign('payroll_line_id')->references('id')->on('payroll_lines')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Phiếu đã mất dòng lương không thể đưa về NOT NULL: xoá chúng (kèm câu hỏi theo khoá ngoại cascade) trước khi đổi cột.
        \Illuminate\Support\Facades\DB::table('payslips')->whereNull('payroll_line_id')->delete();
        Schema::table('payslips', function (Blueprint $table) {
            $table->dropForeign(['payroll_line_id']);
        });
        Schema::table('payslips', function (Blueprint $table) {
            $table->unsignedBigInteger('payroll_line_id')->nullable(false)->change();
        });
        Schema::table('payslips', function (Blueprint $table) {
            $table->foreign('payroll_line_id')->references('id')->on('payroll_lines')->cascadeOnDelete();
        });
    }
};
