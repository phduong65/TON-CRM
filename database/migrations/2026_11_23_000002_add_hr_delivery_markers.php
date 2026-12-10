<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['document_recipients', 'announcement_recipients'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dateTime('notified_at')->nullable()->index();
            });
            DB::table($name)->whereNotNull('notification_id')->update(['notified_at' => now()->utc()->format('Y-m-d H:i:s')]);
        }
    }

    public function down(): void
    {
        foreach (['document_recipients', 'announcement_recipients'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('notified_at');
            });
        }
    }
};
