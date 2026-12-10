<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Quyền Bảng lương và Phiếu lương (M6c). Idempotent (gọi từ DatabaseSeeder và migration 2026_12_01_000015).
 * manager, team_leader, staff chỉ xem phiếu lương của chính mình, không xem lương người khác.
 */
class PayrollPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = ['view-payroll', 'calculate-payroll', 'lock-payroll', 'approve-payroll', 'reopen-payroll', 'export-payroll', 'send-payslips', 'view-own-payslip', 'view-hr-payroll-summary'];

    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $everyone = ['admin', 'hr', 'director', 'manager', 'team_leader', 'staff'];
        $map = [
            'view-payroll' => ['admin', 'hr', 'director'],
            'calculate-payroll' => ['admin', 'hr'],
            'lock-payroll' => ['admin', 'hr'],
            'approve-payroll' => ['admin', 'director'],
            'reopen-payroll' => ['admin'],
            'export-payroll' => ['admin', 'hr'],
            'send-payslips' => ['admin', 'hr'],
            'view-own-payslip' => $everyone,
            'view-hr-payroll-summary' => ['admin', 'hr', 'director'],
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
