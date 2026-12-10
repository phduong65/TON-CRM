<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Quyền Hội nhập nhân sự mới. Idempotent (gọi từ DatabaseSeeder và migration 2026_11_28_000010). */
class OnboardingPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = ['view-onboarding', 'manage-onboarding-templates', 'start-onboarding', 'complete-onboarding-tasks', 'view-own-onboarding'];

    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $all = ['admin', 'hr', 'manager', 'director', 'team_leader', 'staff'];
        $map = [
            'view-onboarding' => ['admin', 'hr', 'director', 'manager'],
            'manage-onboarding-templates' => ['admin', 'hr'],
            'start-onboarding' => ['admin', 'hr', 'manager'],
            'complete-onboarding-tasks' => $all,
            'view-own-onboarding' => $all,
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
