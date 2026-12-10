<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cấu hình đơn vị tham gia BHXH theo chi nhánh (M7). Giai đoạn 1: chỉ lưu và hiển thị. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insurance_unit_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->unique()->constrained('branches')->cascadeOnDelete();
            $table->string('unit_code', 50)->nullable();
            $table->string('agency_name', 200)->nullable();
            $table->string('pay_in_lieu_mode', 20)->default('none'); // none | add_to_salary
            $table->unsignedTinyInteger('payment_due_day')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insurance_unit_settings');
    }
};
