<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_staffing_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sheet_id')->constrained('payroll_staffing_sheets')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained('employee_contracts')->nullOnDelete();
            $table->string('team_name', 150)->nullable();
            $table->string('position_title', 150)->nullable();
            $table->string('contract_type', 100)->nullable();
            $table->string('employment_type', 50)->nullable();
            $table->string('pay_basis', 10)->default('monthly'); // monthly|hourly
            $table->decimal('base_salary', 15, 2)->default(0);
            $table->decimal('performance_salary', 15, 2)->default(0);
            $table->decimal('hourly_rate', 15, 2)->nullable();
            $table->decimal('insured_salary', 15, 2)->default(0);
            $table->boolean('is_insured')->default(true);
            $table->string('insurance_exempt_reason', 50)->nullable();
            $table->string('pit_method', 20)->default('progressive'); // progressive|flat|none
            $table->boolean('has_commitment_08')->default(false);
            $table->unsignedTinyInteger('dependents_count')->default(0);
            $table->json('allowances')->nullable();
            $table->decimal('estimated_gross', 15, 2)->default(0);
            $table->decimal('estimated_employer_cost', 15, 2)->default(0);
            $table->json('warnings')->nullable();
            $table->string('note', 500)->nullable();
            $table->boolean('is_manual_edited')->default(false);
            $table->timestamps();

            $table->unique(['sheet_id', 'employee_id']);
            $table->index('employee_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_staffing_lines');
    }
};
