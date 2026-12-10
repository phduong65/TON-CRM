<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->date('period_start'); // luôn là ngày 1 của tháng
            $table->date('period_end');
            $table->foreignId('staffing_sheet_id')->constrained('payroll_staffing_sheets')->restrictOnDelete();
            $table->string('status', 20)->default('open')->index(); // open|locked|approved|paid
            $table->date('pay_date')->nullable();
            $table->dateTime('calculated_at')->nullable();
            $table->foreignId('calculated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('locked_at')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('paid_at')->nullable();
            $table->unsignedInteger('reopened_count')->default(0);
            $table->boolean('uses_unverified_parameters')->default(false);
            $table->foreignId('unverified_acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('parameter_versions')->nullable();
            $table->string('calculator_version', 20)->nullable();
            $table->json('totals')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'period_start']);
            $table->index(['status', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_periods');
    }
};
