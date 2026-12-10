<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Quyền Cơ cấu nhân sự (bảng lương dự kiến). Idempotent (gọi từ DatabaseSeeder và migration 2026_12_01_000007).
 * export-payroll dùng chung với bảng lương chính thức (6c): người duyệt (director) không được xuất.
 */
class PayrollStaffingPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = ['view-payroll-staffing', 'edit-payroll-staffing', 'approve-payroll-staffing', 'export-payroll'];

    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $map = [
            'view-payroll-staffing' => ['admin', 'hr', 'director'],
            'edit-payroll-staffing' => ['admin', 'hr'],
            'approve-payroll-staffing' => ['admin', 'director'],
            'export-payroll' => ['admin', 'hr'],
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
