<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_line_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('line_id')->constrained('payroll_lines')->cascadeOnDelete();
            $table->foreignId('component_id')->nullable()->constrained('payroll_components')->nullOnDelete();
            $table->string('code', 50);
            $table->string('name', 150);
            $table->string('group', 20); // allowance|kpi|bonus|deduction
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('taxable_amount', 15, 2)->default(0);
            $table->decimal('exempt_amount', 15, 2)->default(0);
            $table->decimal('auto_amount', 15, 2)->nullable(); // giá trị tự tính trước khi sửa tay
            $table->boolean('is_manual')->default(false);
            $table->string('note', 500)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['line_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_line_items');
    }
};
