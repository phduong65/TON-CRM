<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Quyền Thiết lập tính lương. Idempotent (gọi từ DatabaseSeeder và migration 2026_12_01_000004).
 * Xác nhận tham số theo luật chỉ dành cho admin (không director) để tách người nhập và người xác nhận.
 */
class PayrollSettingsPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = ['view-payroll-settings', 'edit-payroll-settings', 'verify-payroll-parameters'];

    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $map = [
            'view-payroll-settings' => ['admin', 'hr', 'director'],
            'edit-payroll-settings' => ['admin', 'hr'],
            'verify-payroll-parameters' => ['admin'],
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
