<?php

use Database\Seeders\HrDashboardPermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        (new HrDashboardPermissionSeeder())->run();
    }

    public function down(): void
    {
        Permission::whereIn('name', HrDashboardPermissionSeeder::PERMISSIONS)->where('guard_name', 'web')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
