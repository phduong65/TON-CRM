<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Quyền Tuyển dụng (M8). Idempotent (gọi từ DatabaseSeeder và migration 2026_12_10_000001). */
class RecruitmentPermissionsSeeder extends Seeder
{
    /** Quyền => vai trò mặc định. 'manage-candidates' chưa cấp cho manager (chờ quyết định nghiệp vụ). */
    public const MAP = [
        'view-recruitment' => ['admin', 'hr', 'director', 'manager'],
        'create-job-requisitions' => ['admin', 'hr', 'manager'],
        'edit-job-requisitions' => ['admin', 'hr', 'manager'],
        'delete-job-requisitions' => ['admin', 'hr'],
        'export-recruitment' => ['admin', 'hr', 'director'],
        'manage-candidates' => ['admin', 'hr'],
        'delete-candidates' => ['admin', 'hr'],
        'schedule-interviews' => ['admin', 'hr', 'manager'],
        'record-interview-results' => ['admin', 'hr', 'director', 'manager'],
        'evaluate-assigned-interviews' => ['admin', 'hr', 'director', 'manager', 'team_leader'],
        'send-offers' => ['admin', 'hr'],
        'manage-recruitment-mail-templates' => ['admin', 'hr'],
        'convert-candidates' => ['admin', 'hr'],
        'manage-recruitment-portal' => ['admin', 'hr'],
    ];

    public const PERMISSIONS = [
        'view-recruitment', 'create-job-requisitions', 'edit-job-requisitions', 'delete-job-requisitions', 'export-recruitment',
        'manage-candidates', 'delete-candidates', 'schedule-interviews', 'record-interview-results', 'evaluate-assigned-interviews',
        'send-offers', 'manage-recruitment-mail-templates', 'convert-candidates', 'manage-recruitment-portal',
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
