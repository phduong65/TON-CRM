<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M13: người duyệt đơn nghỉ phép / yêu cầu theo đội nhóm (chỉ CỘNG THÊM vào quyền duyệt toàn hệ thống). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_leave_approvers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['team_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_leave_approvers');
    }
};
