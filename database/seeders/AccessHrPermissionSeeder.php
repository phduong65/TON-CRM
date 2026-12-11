<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Quyền `access-hr`: cổng vào khu vực Nhân sự (menu + URL quản trị Nhân sự, Lương, Bảo hiểm, Chấm công, Ca làm việc...).
 * Chỉ admin, hr, director. Manager/team_leader/staff KHÔNG có (vẫn dùng được mục tự phục vụ và duyệt đơn).
 * Idempotent (gọi từ DatabaseSeeder và migration 2026_12_16_000001).
 */
class AccessHrPermissionSeeder extends Seeder
{
    public const PERMISSION = 'access-hr';

    public const ROLES = ['admin', 'hr', 'director'];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);
        foreach (self::ROLES as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web'])->givePermissionTo(self::PERMISSION);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
