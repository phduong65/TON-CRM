<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Quyền Cấp tài khoản nhân viên + Người duyệt đơn theo đội nhóm. Idempotent (DatabaseSeeder và migration 2026_11_28_000013). */
class StaffAccountPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = ['provision-staff-accounts', 'manage-team-approvers', 'approve-team-requests'];

    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $map = [
            'provision-staff-accounts' => ['admin', 'hr'],
            'manage-team-approvers' => ['admin', 'hr'],
            // Chỉ có hiệu lực khi người này được cấu hình làm người duyệt của một đội nhóm cụ thể.
            'approve-team-requests' => ['team_leader'],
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
