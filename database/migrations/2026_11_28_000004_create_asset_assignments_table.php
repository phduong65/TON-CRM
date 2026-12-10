<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nguồn sự thật "ai đang giữ gì": lượt giao có returned_on IS NULL.
        Schema::create('asset_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('assigned_on');
            $table->date('returned_on')->nullable();
            $table->foreignId('handover_document_id')->constrained('asset_handover_documents')->restrictOnDelete();
            $table->foreignId('return_document_id')->nullable()->constrained('asset_handover_documents')->restrictOnDelete();
            $table->string('condition_out', 50)->nullable();
            $table->string('condition_in', 50)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('returned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['asset_id', 'returned_on']);
            $table->index(['employee_id', 'returned_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_assignments');
    }
};
