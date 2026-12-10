<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_files', function (Blueprint $table) {
            $table->foreignId('document_type_id')->nullable()->after('employee_id')->constrained('employee_document_types')->nullOnDelete();
            $table->date('expires_on')->nullable()->index();
            $table->index(['employee_id', 'document_type_id']);
        });
    }

    public function down(): void
    {
        Schema::table('employee_files', function (Blueprint $table) {
            $table->dropIndex(['employee_id', 'document_type_id']);
            $table->dropForeign(['document_type_id']);
            $table->dropIndex(['expires_on']);
            $table->dropColumn(['document_type_id', 'expires_on']);
        });
    }
};
