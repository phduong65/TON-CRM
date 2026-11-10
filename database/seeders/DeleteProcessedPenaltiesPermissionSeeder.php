<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Quyền xoá phiếu phạt ĐÃ XỬ LÝ (đã duyệt / từ chối / đã thu hồi). Chỉ cấp cho admin.
 * Idempotent: gọi từ DatabaseSeeder và migration 2026_11_05_000001.
 */
class DeleteProcessedPenaltiesPermissionSeeder extends Seeder
{
    public function run(): void
    {
        Permission::firstOrCreate(['name' => 'delete-processed-penalties', 'guard_name' => 'web']);

        Role::where('name', 'admin')->where('guard_name', 'web')->first()?->givePermissionTo('delete-processed-penalties');

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
