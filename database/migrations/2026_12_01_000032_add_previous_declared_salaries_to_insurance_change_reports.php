<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Giữ con số lương đóng đã khai với cơ quan BHXH ở lần báo trước khi biến động phải báo bổ sung. Chỉ THÊM cột (an toàn MySQL). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('insurance_change_reports', function (Blueprint $table) {
            $table->decimal('previous_from_salary', 15, 2)->nullable()->after('previous_reference_no');
            $table->decimal('previous_to_salary', 15, 2)->nullable()->after('previous_from_salary');
        });
    }

    public function down(): void
    {
        Schema::table('insurance_change_reports', function (Blueprint $table) {
            $table->dropColumn(['previous_from_salary', 'previous_to_salary']);
        });
    }
};
