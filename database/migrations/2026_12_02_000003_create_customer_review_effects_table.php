<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_review_effects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_review_id')->constrained('customer_reviews')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->string('kind', 10); // penalty|reward
            $table->integer('points');
            $table->foreignId('penalty_id')->nullable()->constrained('penalties')->nullOnDelete();
            $table->foreignId('reward_id')->nullable()->constrained('rewards')->nullOnDelete();
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('year');
            $table->timestamps();

            $table->unique(['customer_review_id', 'employee_id', 'kind'], 'cre_review_employee_kind_unique');
            $table->index(['employee_id', 'kind', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_review_effects');
    }
};
