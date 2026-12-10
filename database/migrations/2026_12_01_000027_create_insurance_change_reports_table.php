<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Biến động tăng/giảm/điều chỉnh cần báo cơ quan BHXH (M7) và việc đã báo hay chưa. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insurance_change_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('period_start');
            $table->string('change_type', 10); // new | stop | adjust
            $table->decimal('from_salary', 15, 2)->nullable();
            $table->decimal('to_salary', 15, 2)->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference_no', 100)->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'period_start', 'change_type'], 'insurance_change_unique');
            $table->index('reported_at');
            $table->index(['branch_id', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insurance_change_reports');
    }
};
