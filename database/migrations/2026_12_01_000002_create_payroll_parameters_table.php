<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Chỉ tạo bảng — KHÔNG seed tham số pháp lý nào (giá trị do kế toán/pháp chế nhập). */
    public function up(): void
    {
        Schema::create('payroll_parameters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete(); // null = toàn hệ thống
            $table->unsignedBigInteger('branch_key')->default(0);
            $table->string('key', 100);
            $table->json('value');
            $table->date('effective_from');
            $table->string('legal_basis', 500);
            $table->text('note')->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('locked_at')->nullable(); // đặt khi kỳ lương chốt đầu tiên dùng phiên bản này
            $table->timestamps();

            $table->unique(['key', 'branch_key', 'effective_from']);
            $table->index(['key', 'effective_from']);
            $table->index('verified_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_parameters');
    }
};
