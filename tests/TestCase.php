<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

abstract class TestCase extends BaseTestCase
{
    /**
     * Cấp quyền `access-hr` (cổng khu vực Nhân sự) cho một user, gọi TƯỜNG MINH ở test cần vào route quản trị HR.
     * Không cấp toàn cục: test về cổng phải thấy được user không có quyền này bị chặn.
     */
    protected function grantHrAccess(User $user): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'access-hr', 'guard_name' => 'web']);
        $user->givePermissionTo('access-hr');
        $user->unsetRelation('roles')->unsetRelation('permissions');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }
}
