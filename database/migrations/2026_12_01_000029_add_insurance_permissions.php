<?php

use Database\Seeders\InsurancePermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        (new InsurancePermissionsSeeder)->run();
    }

    public function down(): void
    {
        Permission::whereIn('name', InsurancePermissionsSeeder::PERMISSIONS)->where('guard_name', 'web')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
