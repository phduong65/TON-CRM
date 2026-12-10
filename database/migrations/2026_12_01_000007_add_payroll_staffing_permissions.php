<?php

use Database\Seeders\PayrollStaffingPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        (new PayrollStaffingPermissionsSeeder)->run();
    }

    public function down(): void
    {
        // export-payroll dùng chung với bảng lương (6c) nên không xoá ở đây.
        Permission::whereIn('name', array_diff(PayrollStaffingPermissionsSeeder::PERMISSIONS, ['export-payroll']))->where('guard_name', 'web')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
