<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained('payroll_periods')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('staffing_line_id')->nullable()->constrained('payroll_staffing_lines')->nullOnDelete();
            $table->unsignedBigInteger('contract_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();

            // Ảnh chụp danh tính tại thời điểm tính
            $table->string('employee_code', 50)->nullable();
            $table->string('employee_name', 150)->nullable();
            $table->string('team_name', 150)->nullable();
            $table->string('position_title', 150)->nullable();
            $table->string('contract_type', 100)->nullable();
            $table->string('pay_basis', 10)->default('monthly');

            // Ngày công
            foreach (['standard_days', 'worked_days', 'holiday_worked_days', 'paid_leave_days', 'holiday_days', 'unpaid_leave_days', 'insurance_leave_days', 'paid_days'] as $column) {
                $table->decimal($column, 6, 2)->default(0);
            }
            // Giờ
            foreach (['worked_hours', 'ot_hours_normal', 'ot_hours_rest', 'ot_hours_holiday', 'night_hours'] as $column) {
                $table->decimal($column, 7, 2)->default(0);
            }
            // Tiền (đồng chẵn)
            foreach (['base_salary', 'insured_salary', 'base_pay', 'ot_pay', 'night_pay', 'allowance_total', 'taxable_allowance', 'exempt_allowance', 'kpi', 'bonus',
                'gross', 'exempt_income', 'taxable_income', 'insurance_employee', 'family_deduction', 'assessable_income', 'pit', 'deductions_after_tax', 'net',
                'insurance_employer', 'union_fund', 'total_cost'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
            $table->unsignedTinyInteger('dependents_count')->default(0);
            $table->string('pit_method', 20)->default('progressive');
            $table->boolean('is_insured')->default(true);
            $table->string('insurance_skip_reason', 50)->nullable();
            $table->json('insurance_breakdown')->nullable();
            $table->json('warnings')->nullable();
            $table->boolean('has_manual')->default(false);
            $table->json('attendance_snapshot')->nullable();
            $table->json('snapshot')->nullable();
            $table->timestamps();

            $table->unique(['period_id', 'employee_id']);
            $table->index('employee_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_lines');
    }
};
