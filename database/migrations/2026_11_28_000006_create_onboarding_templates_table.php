<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('onboarding_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique(); // tính cả bản ghi đã xoá mềm
            $table->string('name', 150);
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->json('scope')->nullable(); // team_ids, position_ids, employment_types
            $table->boolean('is_active')->default(true);
            $table->boolean('auto_start')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['is_active', 'branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onboarding_templates');
    }
};
