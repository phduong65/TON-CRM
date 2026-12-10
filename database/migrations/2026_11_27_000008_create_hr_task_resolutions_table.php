<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_task_resolutions', function (Blueprint $table) {
            $table->id();
            $table->string('task_key', 191)->unique();
            $table->string('task_type', 60)->index();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('resolved_at');
            $table->string('note', 1000)->nullable();
            $table->timestamps();
            $table->index(['task_type', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_task_resolutions');
    }
};
