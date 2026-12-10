<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Token link mời kích hoạt tài khoản (broker 'invites'), tách khỏi password_reset_tokens (quên mật khẩu). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_invite_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_invite_tokens');
    }
};
