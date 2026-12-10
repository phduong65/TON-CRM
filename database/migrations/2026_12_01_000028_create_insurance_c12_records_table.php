<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Số liệu mẫu C12 do cơ quan BHXH gửi (nhập tay, giai đoạn 1) kèm file đính kèm lưu private. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insurance_c12_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->date('period_start');
            $table->string('unit_code', 50)->nullable();
            $table->unsignedInteger('headcount')->default(0);
            $table->decimal('insured_salary_fund', 15, 2)->default(0);
            $table->decimal('amount_due', 15, 2)->default(0);
            $table->decimal('amount_paid', 15, 2)->nullable();
            $table->decimal('prior_balance', 15, 2)->default(0); // âm là nợ
            $table->decimal('late_interest', 15, 2)->default(0);
            $table->string('file_path', 500)->nullable();
            $table->string('file_name', 255)->nullable();
            $table->string('match_status', 20)->default('unchecked'); // matched | mismatched | unchecked
            $table->json('mismatches')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'period_start']);
            $table->index('match_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insurance_c12_records');
    }
};
