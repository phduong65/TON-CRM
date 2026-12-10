<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_alert_rules', function (Blueprint $table) {
            $table->id();
            $table->string('type', 60)->unique();
            $table->boolean('is_enabled')->default(true);
            $table->json('params')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_alert_rules');
    }
};
