<?php

use Database\Seeders\DocumentCompliancePermissionsSeeder;
use Database\Seeders\EmployeeDocumentTypeSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        (new DocumentCompliancePermissionsSeeder())->run();
        (new EmployeeDocumentTypeSeeder())->run();
    }

    public function down(): void
    {
        Permission::whereIn('name', ['view-document-compliance', 'manage-document-types'])->where('guard_name', 'web')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
