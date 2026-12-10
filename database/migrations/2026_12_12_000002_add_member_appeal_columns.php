<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Khiếu nại của thành viên liên đới: appeals.penalty_member_id (null = khiếu nại của NV chính)
 * và penalty_members.refunded_at (đã hoàn điểm riêng -> chống hoàn trùng). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('penalty_members', 'refunded_at')) {
            Schema::table('penalty_members', function (Blueprint $table) {
                $table->timestamp('refunded_at')->nullable();
            });
        }

        if (! Schema::hasColumn('appeals', 'penalty_member_id')) {
            Schema::table('appeals', function (Blueprint $table) {
                $table->foreignId('penalty_member_id')->nullable()->constrained('penalty_members')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('appeals', 'penalty_member_id')) {
            Schema::table('appeals', function (Blueprint $table) {
                $table->dropConstrainedForeignId('penalty_member_id');
            });
        }

        if (Schema::hasColumn('penalty_members', 'refunded_at')) {
            Schema::table('penalty_members', function (Blueprint $table) {
                $table->dropColumn('refunded_at');
            });
        }
    }
};
