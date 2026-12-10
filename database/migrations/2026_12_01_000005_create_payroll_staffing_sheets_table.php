<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_staffing_sheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->date('period_start'); // luôn là ngày 1 của tháng
            $table->string('status', 20)->default('draft')->index(); // draft|approved
            $table->date('due_on')->nullable()->index();
            $table->string('source', 20)->default('contracts'); // contracts|previous|manual
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->unsignedInteger('reopened_count')->default(0);
            $table->string('last_reopen_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_staffing_sheets');
    }
};
