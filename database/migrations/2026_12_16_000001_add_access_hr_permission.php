<?php

use Database\Seeders\AccessHrPermissionSeeder;
use Database\Seeders\HrRoleOperationalPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new AccessHrPermissionSeeder())->run();
        (new HrRoleOperationalPermissionsSeeder())->run();
    }

    public function down(): void
    {
        // Cố ý để trống: rollback không được xoá `access-hr` hay thu hồi quyền của role hr, vì sẽ khoá
        // toàn bộ khu vực Nhân sự (route đang gắn can:access-hr) hoặc làm mất quyền admin đã cấu hình tay.
    }
};
