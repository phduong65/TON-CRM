<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Giữ lịch sử đã báo cơ quan BHXH khi biến động phải báo bổ sung: thông tin lần báo trước chuyển sang previously_*,
 * resubmit_required đánh dấu đang chờ báo lại. Chỉ THÊM cột (không đụng chỉ mục nào) nên an toàn trên MySQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('insurance_change_reports', function (Blueprint $table) {
            $table->timestamp('previously_reported_at')->nullable()->after('reported_by');
            $table->foreignId('previously_reported_by')->nullable()->after('previously_reported_at')->constrained('users')->nullOnDelete();
            $table->string('previous_reference_no', 100)->nullable()->after('previously_reported_by');
            $table->boolean('resubmit_required')->default(false)->after('previous_reference_no');
            $table->string('resubmit_reason', 20)->nullable()->after('resubmit_required'); // changed | invalid
        });
    }

    public function down(): void
    {
        Schema::table('insurance_change_reports', function (Blueprint $table) {
            $table->dropForeign(['previously_reported_by']);
        });
        Schema::table('insurance_change_reports', function (Blueprint $table) {
            $table->dropColumn(['previously_reported_at', 'previously_reported_by', 'previous_reference_no', 'resubmit_required', 'resubmit_reason']);
        });
    }
};
