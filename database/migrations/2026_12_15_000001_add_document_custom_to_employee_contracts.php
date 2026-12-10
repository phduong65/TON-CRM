<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_contracts', function (Blueprint $table) {
            // true = văn bản đã được tuỳ chỉnh riêng cho hợp đồng này (không còn theo mẫu chung).
            $table->boolean('document_custom')->default(false)->after('document_format');
        });
    }

    public function down(): void
    {
        Schema::table('employee_contracts', function (Blueprint $table) {
            $table->dropColumn('document_custom');
        });
    }
};
