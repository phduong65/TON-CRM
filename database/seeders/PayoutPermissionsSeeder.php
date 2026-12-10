<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Quyền Bảng chi lương (M6d). Idempotent (gọi từ DatabaseSeeder và migration 2026_12_01_000023).
 * Xuất file ngân hàng còn đòi view-sensitive-employee-data (kiểm trong controller): director xem được bảng chi nhưng không thấy số tài khoản.
 */
class PayoutPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = ['view-payouts', 'create-payouts', 'export-payouts'];

    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $map = [
            'view-payouts' => ['admin', 'hr', 'director'],
            'create-payouts' => ['admin', 'hr'],
            'export-payouts' => ['admin', 'hr'],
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
