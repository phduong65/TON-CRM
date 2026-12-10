<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset_assignments', function (Blueprint $table) {
            $table->unsignedTinyInteger('return_percentage')->nullable();
            $table->string('return_description', 500)->nullable();
            $table->string('return_photo_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('asset_assignments', function (Blueprint $table) {
            $table->dropColumn(['return_percentage', 'return_description', 'return_photo_path']);
        });
    }
};
