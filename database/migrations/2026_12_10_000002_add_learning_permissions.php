<?php

use Database\Seeders\LearningPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        (new LearningPermissionsSeeder())->run();
    }

    public function down(): void
    {
        Permission::whereIn('name', LearningPermissionsSeeder::PERMISSIONS)->where('guard_name', 'web')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
