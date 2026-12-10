<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('onboarding_template_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('onboarding_templates')->cascadeOnDelete();
            $table->string('phase', 30);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('assignee_role', 20);
            $table->string('due_anchor', 20)->default('start');
            $table->smallInteger('due_offset_days')->default(0); // có dấu: âm = trước mốc
            $table->boolean('is_required')->default(true);
            $table->string('action_route', 100)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['template_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onboarding_template_tasks');
    }
};
