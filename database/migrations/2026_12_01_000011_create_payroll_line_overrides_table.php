<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_line_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('line_id')->constrained('payroll_lines')->cascadeOnDelete();
            $table->string('field', 40); // whitelist trong PayrollLine::OVERRIDABLE
            $table->string('auto_value', 30)->nullable();
            $table->string('manual_value', 30);
            $table->string('reason', 500);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['line_id', 'field']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_line_overrides');
    }
};
