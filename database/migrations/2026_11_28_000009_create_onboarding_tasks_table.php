<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('onboarding_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('onboarding_id')->constrained()->cascadeOnDelete();
            $table->foreignId('template_task_id')->nullable()->constrained('onboarding_template_tasks')->nullOnDelete();
            // Bản chụp nội dung việc tại thời điểm bắt đầu: sửa/xoá mẫu sau đó không ảnh hưởng
            $table->string('phase', 30);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('assignee_type', 20);
            $table->boolean('is_required')->default(true);
            $table->string('action_route', 100)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('assignee_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['onboarding_id', 'sort_order']);
            $table->index(['assignee_user_id', 'done_at']);
            $table->index(['due_date', 'done_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onboarding_tasks');
    }
};
