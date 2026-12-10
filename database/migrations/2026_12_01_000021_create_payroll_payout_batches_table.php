<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bảng chi lương (M6d): một lô chi theo kỳ + hình thức (ngân hàng hoặc tiền mặt). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_payout_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained('payroll_periods')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('code', 30)->unique();
            $table->string('type', 10);
            $table->string('status', 20)->default('draft')->index();
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->unsignedInteger('person_count')->default(0);
            $table->string('bank_template', 50)->nullable();
            $table->dateTime('exported_at')->nullable();
            $table->foreignId('exported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('paid_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->dateTime('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['period_id', 'status']);
            $table->index('branch_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_payout_batches');
    }
};
