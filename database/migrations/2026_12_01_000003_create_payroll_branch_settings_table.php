<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_branch_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('wage_region', 5); // I|II|III|IV
            $table->string('standard_days_mode', 10)->default('builder'); // builder|fixed|schedule
            $table->decimal('standard_days_fixed', 5, 2)->nullable();
            $table->decimal('standard_hours_per_day', 4, 2)->default(8);
            $table->unsignedTinyInteger('staffing_due_day')->nullable();
            $table->unsignedTinyInteger('pay_day')->nullable();
            $table->boolean('require_timesheet_confirmation')->default(true);
            $table->boolean('require_separate_approver')->default(true);
            $table->boolean('night_premium_enabled')->default(false);
            $table->unsignedTinyInteger('payslip_question_days')->default(5);
            $table->decimal('attendance_mismatch_threshold_days', 4, 2)->default(0.5);
            $table->boolean('payslip_email_include_amounts')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_branch_settings');
    }
};
