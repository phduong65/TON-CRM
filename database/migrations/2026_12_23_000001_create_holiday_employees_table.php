<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Giới hạn ngày nghỉ lễ theo từng nhân viên trong bộ phận: nếu 1 bộ phận (holiday_teams) có ít nhất
 * 1 nhân viên được liệt kê ở đây thì CHỈ những nhân viên đó của bộ phận được nghỉ; bộ phận không có
 * nhân viên nào được liệt kê thì cả bộ phận nghỉ như cũ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holiday_employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('holiday_id')->constrained('holidays')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['holiday_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holiday_employees');
    }
};
