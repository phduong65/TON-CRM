<?php

use Database\Seeders\StaffAccountPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        (new StaffAccountPermissionsSeeder())->run();
    }

    public function down(): void
    {
        Permission::whereIn('name', StaffAccountPermissionsSeeder::PERMISSIONS)->where('guard_name', 'web')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
