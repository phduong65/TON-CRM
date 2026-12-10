<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Quyền Trung tâm Việc cần xử lý. Idempotent (gọi từ DatabaseSeeder và migration 2026_11_27_000011).
 */
class HrInboxPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = ['view-hr-inbox', 'resolve-hr-inbox', 'export-hr-inbox', 'manage-hr-alert-settings', 'manage-hr-recurring-tasks'];

    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $map = [
            'view-hr-inbox' => ['admin', 'hr', 'director', 'manager'],
            'resolve-hr-inbox' => ['admin', 'hr', 'director', 'manager'],
            'export-hr-inbox' => ['admin', 'hr', 'director'],
            'manage-hr-alert-settings' => ['admin', 'hr'],
            'manage-hr-recurring-tasks' => ['admin', 'hr'],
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
