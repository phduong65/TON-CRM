<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_review_effects', function (Blueprint $table) {
            // Tên ca của NV tại thời điểm đánh giá (cho tin Zalo của n8n); null nếu không xác định được ca.
            $table->string('shift_name', 100)->nullable()->after('year');
        });
    }

    public function down(): void
    {
        Schema::table('customer_review_effects', function (Blueprint $table) {
            $table->dropColumn('shift_name');
        });
    }
};
