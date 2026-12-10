<?php

use Database\Seeders\PayrollSettingsPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        (new PayrollSettingsPermissionsSeeder)->run();
    }

    public function down(): void
    {
        Permission::whereIn('name', PayrollSettingsPermissionsSeeder::PERMISSIONS)->where('guard_name', 'web')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
