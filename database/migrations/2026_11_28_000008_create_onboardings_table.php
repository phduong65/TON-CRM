<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('onboardings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('onboarding_templates')->nullOnDelete();
            $table->string('template_name', 150); // snapshot
            $table->date('start_date');
            $table->string('status', 20)->default('active'); // active | completed | cancelled
            $table->foreignId('hr_owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('manager_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('it_owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('buddy_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->unsignedSmallInteger('total_tasks')->default(0);
            $table->unsignedSmallInteger('done_tasks')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'status']);
            $table->index(['status', 'start_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onboardings');
    }
};
