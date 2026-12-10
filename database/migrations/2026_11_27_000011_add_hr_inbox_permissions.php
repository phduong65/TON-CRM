<?php

use Database\Seeders\HrInboxPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        (new HrInboxPermissionsSeeder())->run();
    }

    public function down(): void
    {
        Permission::whereIn('name', HrInboxPermissionsSeeder::PERMISSIONS)->where('guard_name', 'web')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
