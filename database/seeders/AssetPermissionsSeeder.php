<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Quyền Thiết bị, tài sản. Idempotent (gọi từ DatabaseSeeder và migration 2026_11_28_000005).
 * Khu vực Tài sản không nằm sau cổng access-hr nên view-assets KHÔNG cấp sẵn cho manager; cần thì tick ở Vai trò & Quyền hạn.
 * Phạm vi dữ liệu theo chi nhánh do AssetAccess quyết định (manage-assets-all-branches).
 */
class AssetPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = ['view-assets', 'create-assets', 'edit-assets', 'delete-assets', 'assign-assets', 'export-assets', 'manage-assets-all-branches'];

    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $map = [
            'view-assets' => ['admin', 'hr', 'director'],
            'create-assets' => ['admin', 'hr'],
            'edit-assets' => ['admin', 'hr'],
            'delete-assets' => ['admin', 'hr'],
            'assign-assets' => ['admin', 'hr'],
            'export-assets' => ['admin', 'hr', 'director'],
            'manage-assets-all-branches' => ['admin', 'hr'],
        ];

        foreach ($map as $permission => $roles) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
            foreach ($roles as $roleName) {
                Role::where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
            }
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
