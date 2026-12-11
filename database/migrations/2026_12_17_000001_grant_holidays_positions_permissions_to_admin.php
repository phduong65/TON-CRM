<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Bảo đảm role admin có quyền Ngày nghỉ lễ + Chức danh trên DB đã có sẵn (deploy không chạy seeder).
 * Chỉ cấp cho admin, không đụng role khác để không hoàn tác các thay đổi quyền đã chỉnh sau này. Idempotent.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'view-holidays', 'create-holidays', 'edit-holidays', 'delete-holidays',
        'view-positions', 'create-positions', 'edit-positions', 'delete-positions',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        Role::where('name', 'admin')->where('guard_name', 'web')->first()?->givePermissionTo(self::PERMISSIONS);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Cố ý để trống: không thu hồi quyền admin đã có khi rollback.
    }
};
