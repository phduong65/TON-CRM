<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Người sửa nội dung gần nhất: người xác nhận phải khác cả người tạo lẫn người sửa cuối. */
    public function up(): void
    {
        Schema::table('payroll_parameters', function (Blueprint $table) {
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payroll_parameters', function (Blueprint $table) {
            $table->dropConstrainedForeignId('updated_by');
        });
    }
};
