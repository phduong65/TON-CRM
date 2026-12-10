<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ShiftCoverageAndAttendanceAlertsPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'view-shift-coverage',
            'manage-shift-coverage',
            'view-attendance-alerts',
            'manage-attendance-alerts',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        foreach (['admin', 'manager', 'director'] as $roleName) {
            Role::where('name', $roleName)->where('guard_name', 'web')->first()
                ?->givePermissionTo($permissions);
        }

        Role::where('name', 'team_leader')->where('guard_name', 'web')->first()
            ?->givePermissionTo(['view-shift-coverage', 'view-attendance-alerts']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
