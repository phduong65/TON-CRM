<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Quyền Thiết bị, tài sản. Idempotent (gọi từ DatabaseSeeder và migration 2026_11_28_000005).
 * Phạm vi dữ liệu theo chi nhánh do HrAccess quyết định (view-hr-team / manage-hr-all-branches).
 */
class AssetPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = ['view-assets', 'create-assets', 'edit-assets', 'delete-assets', 'assign-assets', 'export-assets'];

    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $map = [
            'view-assets' => ['admin', 'hr', 'director', 'manager'],
            'create-assets' => ['admin', 'hr'],
            'edit-assets' => ['admin', 'hr'],
            'delete-assets' => ['admin', 'hr'],
            'assign-assets' => ['admin', 'hr'],
            'export-assets' => ['admin', 'hr', 'director'],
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
