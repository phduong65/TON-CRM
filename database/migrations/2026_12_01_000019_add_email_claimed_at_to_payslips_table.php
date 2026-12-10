<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Trạng thái "đang gửi email" tách khỏi "đã gửi": tiến trình chết giữa chừng thì lượt giành quá hạn được gửi lại. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payslips', function (Blueprint $table) {
            $table->dateTime('email_claimed_at')->nullable()->after('emailed_at');
        });
    }

    public function down(): void
    {
        Schema::table('payslips', function (Blueprint $table) {
            $table->dropColumn('email_claimed_at');
        });
    }
};
