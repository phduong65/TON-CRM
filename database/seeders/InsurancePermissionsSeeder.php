<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Quyền Bảo hiểm xã hội (M7). Idempotent (gọi từ DatabaseSeeder và migration 2026_12_01_000029). */
class InsurancePermissionsSeeder extends Seeder
{
    public const PERMISSIONS = ['view-insurance', 'manage-insurance', 'edit-insurance-settings', 'export-insurance', 'upload-c12'];

    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $map = [
            'view-insurance' => ['admin', 'hr', 'director'],
            'manage-insurance' => ['admin', 'hr'],
            'edit-insurance-settings' => ['admin', 'hr'],
            'export-insurance' => ['admin', 'hr'],
            'upload-c12' => ['admin', 'hr'],
        ];
        foreach ($map as $permission => $roles) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
            foreach ($roles as $roleName) {
                Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web'])->givePermissionTo($permission);
            }
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
