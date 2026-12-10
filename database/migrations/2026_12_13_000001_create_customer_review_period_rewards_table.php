<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sổ thưởng cuối kỳ (tuần/tháng) theo % review tốt: unique(employee, kỳ) bảo đảm mỗi NV chỉ được thưởng một lần mỗi kỳ.
        Schema::create('customer_review_period_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('period_type', 10); // week|month
            $table->string('period_key', 10);  // 2026-W50 | 2026-11
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedInteger('good_count');
            $table->unsignedInteger('total_count');
            $table->unsignedInteger('points');
            $table->foreignId('reward_id')->nullable()->constrained('rewards')->nullOnDelete();
            $table->timestamps();

            $table->unique(['employee_id', 'period_type', 'period_key'], 'crpr_employee_period_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_review_period_rewards');
    }
};
