<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Nhân viên (staff, team_leader) cần vào /appeals để tạo & theo dõi khiếu nại của chính mình.
 * Trang index tự lọc theo người liên quan nên chỉ cần view-appeals (không cấp review-appeals).
 * Idempotent: chạy lại không lỗi; bỏ qua role chưa tồn tại.
 */
return new class extends Migration
{
    public function up(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $viewAppeals = Permission::firstOrCreate(['name' => 'view-appeals', 'guard_name' => 'web']);

        foreach (['team_leader', 'staff'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role && ! $role->hasPermissionTo($viewAppeals)) {
                $role->givePermissionTo($viewAppeals);
            }
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Cố ý no-op: không gỡ quyền vì không biết quyền đã có sẵn từ trước hay do migration này cấp;
        // gỡ nhầm sẽ làm nhân viên mất truy cập /appeals.
    }
};
