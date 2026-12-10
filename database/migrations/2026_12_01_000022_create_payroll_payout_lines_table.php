<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dòng chi lương (M6d). Thông tin ngân hàng là ảnh chụp (mã hoá) tại thời điểm lập.
 * active_line_key = payroll_line_id khi lô chưa huỷ, NULL khi huỷ; unique index là chốt chặn cuối để một dòng lương không bị chi hai lần.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_payout_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('payroll_payout_batches')->cascadeOnDelete();
            $table->foreignId('payroll_line_id')->constrained('payroll_lines')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->text('bank_name')->nullable();
            $table->text('bank_account')->nullable();
            $table->string('bank_account_last4', 4)->nullable();
            $table->text('account_holder')->nullable();
            $table->string('bank_branch')->nullable();
            $table->dateTime('received_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('active_line_key')->nullable()->unique();
            $table->timestamps();

            $table->index('batch_id');
            $table->index('payroll_line_id');
            $table->index('employee_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_payout_lines');
    }
};
