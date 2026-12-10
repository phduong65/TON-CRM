<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('branch_id')->constrained('teams')->nullOnDelete();
            // 0 = chưa đặt định biên (không bao giờ tính là vượt định biên).
            $table->unsignedInteger('headcount_quota')->default(0)->after('is_active');
            $table->unsignedInteger('sort_order')->default(0)->after('headcount_quota');
            $table->index(['branch_id', 'parent_id', 'sort_order'], 'teams_branch_parent_sort_index');
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropIndex('teams_branch_parent_sort_index');
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn(['headcount_quota', 'sort_order']);
        });
    }
};
