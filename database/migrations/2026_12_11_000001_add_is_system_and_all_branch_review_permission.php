<?php

use Database\Seeders\ReviewIntegrationSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * - Cờ `is_system` bền vững cho quy chế/vi phạm hệ thống của tích hợp đánh giá khách (không dựa vào tên).
 * - Quyền `view-all-branch-customer-reviews` (xem/huỷ/gán đánh giá mọi chi nhánh).
 * Seeder (idempotent) đặt cờ cho dữ liệu đã seed (theo review_violation_map + tên) và cấp quyền.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['regulations', 'violations'] as $table) {
            if (! Schema::hasColumn($table, 'is_system')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->boolean('is_system')->default(false);
                });
            }
        }

        (new ReviewIntegrationSeeder())->run();
    }

    public function down(): void
    {
        foreach (['regulations', 'violations'] as $table) {
            if (Schema::hasColumn($table, 'is_system')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('is_system'));
            }
        }
        Permission::where('name', 'view-all-branch-customer-reviews')->where('guard_name', 'web')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
