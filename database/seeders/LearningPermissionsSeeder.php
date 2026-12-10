<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Quyền Đào tạo nội bộ (M11). Idempotent (gọi từ DatabaseSeeder và migration 2026_12_10_000002). */
class LearningPermissionsSeeder extends Seeder
{
    public const MAP = [
        'view-courses' => ['admin', 'hr', 'director', 'manager', 'team_leader'],
        'manage-courses' => ['admin', 'hr'],
        'assign-courses' => ['admin', 'hr', 'manager'],
        'grade-quizzes' => ['admin', 'hr', 'manager'],
        'view-learning-tracking' => ['admin', 'hr', 'director', 'manager'],
        'export-learning-tracking' => ['admin', 'hr', 'director'],
        'view-own-learning' => ['admin', 'hr', 'director', 'manager', 'team_leader', 'staff'],
    ];

    public const PERMISSIONS = [
        'view-courses', 'manage-courses', 'assign-courses', 'grade-quizzes',
        'view-learning-tracking', 'export-learning-tracking', 'view-own-learning',
    ];

    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (self::MAP as $permission => $roles) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
            foreach ($roles as $roleName) {
                Role::where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
            }
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
