<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Danh sách đóng BHXH theo tháng (M7): ảnh chụp từ payroll_lines.insurance_breakdown khi kỳ lương được chốt.
 * Chỉ lưu lại số đã có ở bảng lương, không tính lại.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insurance_monthly_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained('payroll_periods')->cascadeOnDelete();
            $table->foreignId('payroll_line_id')->nullable()->constrained('payroll_lines')->nullOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->date('period_start')->index();
            foreach (['insured_salary', 'base_social', 'base_unemployment',
                'emp_retirement', 'emp_health', 'emp_unemployment',
                'er_sickness', 'er_retirement', 'er_occupational', 'er_health', 'er_unemployment', 'er_union_fund',
                'employee_total', 'employer_total', 'total'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
            $table->boolean('is_insured')->default(false);
            $table->string('skip_reason', 50)->nullable();
            $table->string('change_type', 10)->default('none'); // new | stop | adjust | none
            $table->decimal('previous_insured_salary', 15, 2)->nullable();
            $table->timestamps();

            $table->unique(['period_id', 'employee_id']);
            $table->index(['branch_id', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insurance_monthly_lines');
    }
};
