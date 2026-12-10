<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Khoá duy nhất của biến động BHXH thêm chi nhánh: nhân viên có dòng ở 2 chi nhánh cùng tháng không còn đụng khoá làm rollback việc dựng danh sách.
 * An toàn MySQL: khoá ngoại employee_id có thể đang dựa vào chỉ mục unique cũ (employee_id đứng đầu), nên tạo chỉ mục thay thế TRƯỚC khi xoá nó.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('insurance_change_reports', function (Blueprint $table) {
            $table->index('employee_id', 'insurance_change_employee_idx');
            $table->unique(['branch_id', 'employee_id', 'period_start', 'change_type'], 'insurance_change_branch_unique');
        });
        Schema::table('insurance_change_reports', function (Blueprint $table) {
            $table->dropUnique('insurance_change_unique');
        });
    }

    /** Hạn chế: không quay lại được nếu cùng nhân viên đã có biến động cùng tháng và loại ở 2 chi nhánh (unique cũ không có chi nhánh). */
    public function down(): void
    {
        $duplicate = \Illuminate\Support\Facades\DB::table('insurance_change_reports')->select('employee_id', 'period_start', 'change_type')
            ->groupBy('employee_id', 'period_start', 'change_type')->havingRaw('COUNT(*) > 1')->exists();
        if ($duplicate) {
            throw new \RuntimeException('Không thể rollback 000030: có nhân viên đã có biến động BHXH cùng tháng và loại ở nhiều chi nhánh. Hãy gộp hoặc xoá các bản ghi trùng trước.');
        }
        Schema::table('insurance_change_reports', function (Blueprint $table) {
            $table->unique(['employee_id', 'period_start', 'change_type'], 'insurance_change_unique');
        });
        Schema::table('insurance_change_reports', function (Blueprint $table) {
            $table->dropUnique('insurance_change_branch_unique');
            $table->dropIndex('insurance_change_employee_idx');
        });
    }
};
