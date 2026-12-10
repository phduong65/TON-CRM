<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('reference_code', 30)->unique();
            $table->foreignId('integration_client_id')->nullable()->constrained('integration_clients')->nullOnDelete();
            $table->string('source_system', 20);
            $table->string('event_id', 64);
            $table->string('external_session_id', 64);
            // Chỉ đặt khi review được tính điểm (pss:{session_id}) → chống spam 1 phiên 1 lượt.
            $table->string('scoring_key', 100)->nullable()->unique();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('branch_code_raw', 50)->nullable();
            $table->string('source', 20);
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('sentiment', 20); // good|neutral|bad|no_scan
            $table->string('reason_category', 20)->nullable();
            $table->json('issue_tags')->nullable();
            $table->json('category_ratings')->nullable();
            $table->text('comment')->nullable();
            $table->string('table_label')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->date('business_date');
            $table->json('served_by_raw')->nullable();
            $table->json('integrity_flags')->nullable();
            $table->string('status', 30)->default('recorded_no_points'); // scored|recorded_no_points|unassigned|duplicate_session|voided
            $table->integer('points_total')->default(0);
            $table->boolean('capped')->default(false);
            $table->json('payload')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['source_system', 'event_id']);
            $table->index(['branch_id', 'occurred_at']);
            $table->index(['status', 'occurred_at']);
            $table->index(['sentiment', 'occurred_at']);
            $table->index('external_session_id');
            $table->index('business_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_reviews');
    }
};
