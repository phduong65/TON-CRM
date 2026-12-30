<?php

use Database\Seeders\AssetPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Tách Tài sản khỏi cổng access-hr. Trước đây manager có view-assets nhưng bị cổng chặn; bỏ cổng mà giữ quyền thì
 * mọi manager tự nhiên thấy tài sản, nên thu hồi quyền mặc định này khi role chưa có access-hr.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new AssetPermissionsSeeder())->run();

        $manager = Role::where('name', 'manager')->where('guard_name', 'web')->first();
        if ($manager && ! $manager->permissions->contains('name', 'access-hr')) {
            $manager->permissions()->detach($manager->permissions->where('name', 'view-assets')->modelKeys());
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Cố ý để trống: không tự cấp lại quyền đã thu hồi. */
    public function down(): void {}
};
