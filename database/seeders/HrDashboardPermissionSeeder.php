<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Quyền Bảng điều hành nhân sự. Idempotent (gọi từ DatabaseSeeder và migration 2026_11_27_000012).
 */
class HrDashboardPermissionSeeder extends Seeder
{
    public const PERMISSIONS = ['view-hr-dashboard'];

    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $map = ['view-hr-dashboard' => ['admin', 'hr', 'director', 'manager']];

        foreach ($map as $permission => $roles) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
            foreach ($roles as $roleName) {
                Role::where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
            }
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
