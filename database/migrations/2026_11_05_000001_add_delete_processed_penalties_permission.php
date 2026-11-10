<?php

use Database\Seeders\DeleteProcessedPenaltiesPermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        (new DeleteProcessedPenaltiesPermissionSeeder())->run();
    }

    public function down(): void
    {
        Permission::where('name', 'delete-processed-penalties')->where('guard_name', 'web')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
