<?php

use Database\Seeders\ReviewIntegrationSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        (new ReviewIntegrationSeeder())->run();
    }

    public function down(): void
    {
        Permission::whereIn('name', ['view-customer-reviews', 'manage-customer-reviews', 'manage-review-settings'])
            ->where('guard_name', 'web')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
