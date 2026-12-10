<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Quyền Sơ đồ tổ chức & Định biên. Idempotent (gọi từ DatabaseSeeder và migration 2026_11_27_000003).
 */
class OrgChartPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $map = [
            'view-org-chart' => ['admin', 'hr', 'director', 'manager'],
            'edit-headcount' => ['admin', 'hr', 'director'],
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
