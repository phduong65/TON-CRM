<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Phiếu bàn giao/thu hồi: không sửa, không xoá sau khi lập.
        Schema::create('asset_handover_documents', function (Blueprint $table) {
            $table->id();
            $table->string('doc_no', 30)->unique();
            $table->string('kind', 20); // handover | return
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->date('issued_on');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('employee_snapshot')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index('employee_id');
            $table->index(['branch_id', 'issued_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_handover_documents');
    }
};
