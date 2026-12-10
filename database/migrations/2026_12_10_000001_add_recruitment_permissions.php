<?php

use Database\Seeders\RecruitmentPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        (new RecruitmentPermissionsSeeder())->run();
    }

    public function down(): void
    {
        Permission::whereIn('name', RecruitmentPermissionsSeeder::PERMISSIONS)->where('guard_name', 'web')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
