<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_line_id')->unique()->constrained('payroll_lines')->cascadeOnDelete();
            $table->foreignId('period_id')->constrained('payroll_periods')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version')->default(1);
            $table->dateTime('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('emailed_at')->nullable();
            $table->string('email_error', 300)->nullable();
            $table->dateTime('app_notified_at')->nullable();
            $table->dateTime('first_viewed_at')->nullable();
            $table->dateTime('last_viewed_at')->nullable();
            $table->unsignedInteger('view_count')->default(0);
            $table->dateTime('revoked_at')->nullable();
            $table->date('question_deadline')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'published_at']);
            $table->index('period_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslips');
    }
};
