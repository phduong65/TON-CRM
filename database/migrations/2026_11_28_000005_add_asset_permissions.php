<?php

use Database\Seeders\AssetPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        (new AssetPermissionsSeeder())->run();
    }

    public function down(): void
    {
        Permission::whereIn('name', AssetPermissionsSeeder::PERMISSIONS)->where('guard_name', 'web')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
