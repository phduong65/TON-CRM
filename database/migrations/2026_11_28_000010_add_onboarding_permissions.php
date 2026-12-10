<?php

use Database\Seeders\OnboardingPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        (new OnboardingPermissionsSeeder())->run();
    }

    public function down(): void
    {
        Permission::whereIn('name', OnboardingPermissionsSeeder::PERMISSIONS)->where('guard_name', 'web')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
