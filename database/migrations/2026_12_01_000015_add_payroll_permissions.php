<?php

use Database\Seeders\PayrollPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        (new PayrollPermissionsSeeder)->run();
    }

    public function down(): void
    {
        // export-payroll thuộc cơ cấu nhân sự (6b) nên không xoá ở đây.
        Permission::whereIn('name', array_diff(PayrollPermissionsSeeder::PERMISSIONS, ['export-payroll']))->where('guard_name', 'web')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
