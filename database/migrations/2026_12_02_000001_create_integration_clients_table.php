<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('key_id', 40)->unique();
            $table->char('token_hash', 64);
            $table->text('signing_secret'); // cast 'encrypted' ở model
            $table->json('allowed_ips')->nullable();
            $table->json('abilities');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_clients');
    }
};
