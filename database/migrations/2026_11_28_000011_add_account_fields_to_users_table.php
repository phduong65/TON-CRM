<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M13: trạng thái vòng đời tài khoản nhân viên (lần đăng nhập cuối, buộc đổi mật khẩu, người cấp...). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_login_at')->nullable()->after('status');
            $table->boolean('must_change_password')->default(false)->after('last_login_at');
            $table->timestamp('password_set_at')->nullable()->after('must_change_password');
            $table->timestamp('provisioned_at')->nullable()->after('password_set_at');
            $table->foreignId('provisioned_by')->nullable()->after('provisioned_at')->constrained('users')->nullOnDelete();
            $table->timestamp('invited_at')->nullable()->after('provisioned_by');
            $table->index('last_login_at');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['provisioned_by']);
            $table->dropIndex(['last_login_at']);
            $table->dropIndex(['status']);
            $table->dropColumn(['last_login_at', 'must_change_password', 'password_set_at', 'provisioned_at', 'provisioned_by', 'invited_at']);
        });
    }
};
