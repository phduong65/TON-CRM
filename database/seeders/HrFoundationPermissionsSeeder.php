<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class HrFoundationPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $all = ['create-employees', 'manage-hr-all-branches', 'view-hr-team', 'view-hr-profiles', 'edit-hr-profiles',
            'view-sensitive-employee-data', 'view-employee-contracts', 'manage-employee-contracts',
            'view-documents', 'manage-documents', 'publish-documents', 'acknowledge-documents',
            'view-announcements', 'manage-announcements', 'send-announcements', 'acknowledge-announcements',
            'export-document-receipts', 'export-announcement-receipts'];
        foreach ($all as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        foreach (['admin', 'hr'] as $name) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web'])->givePermissionTo($all);
        }
        $staff = ['view-hr-profiles', 'view-documents', 'acknowledge-documents', 'view-announcements', 'acknowledge-announcements', 'view-employee-contracts'];
        foreach (['manager', 'director', 'team_leader', 'staff'] as $name) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            $role->givePermissionTo($staff);
            if (in_array($name, ['manager', 'director'], true)) {
                $role->givePermissionTo(['view-hr-team', 'manage-documents', 'publish-documents', 'manage-announcements', 'send-announcements']);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
