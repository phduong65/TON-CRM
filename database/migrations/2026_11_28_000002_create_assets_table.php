<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique(); // unique tính cả bản ghi đã xoá mềm
            $table->string('name', 150);
            $table->foreignId('asset_category_id')->constrained('asset_categories')->restrictOnDelete();
            $table->string('type', 20); // physical | digital
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->date('purchase_date')->nullable();
            $table->decimal('original_value', 15, 2)->default(0);
            $table->unsignedSmallInteger('useful_life_months')->nullable();
            $table->string('status', 20)->default('stock'); // stock|in_use|repair|lost|disposed
            $table->date('disposed_on')->nullable();
            $table->string('condition', 50)->nullable();
            $table->string('serial_no', 100)->nullable();
            $table->string('vendor', 150)->nullable();
            // Riêng tài sản số (phần mềm/tài khoản). Không lưu mật khẩu.
            $table->string('plan_name', 150)->nullable();
            $table->unsignedSmallInteger('seats')->default(1);
            $table->date('renewal_date')->nullable();
            $table->unsignedSmallInteger('renewal_cycle_months')->nullable();
            $table->decimal('renewal_cost', 15, 2)->nullable();
            $table->string('account_ref', 255)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['branch_id', 'status']);
            $table->index('asset_category_id');
            $table->index(['type', 'renewal_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assets');
    }
};
