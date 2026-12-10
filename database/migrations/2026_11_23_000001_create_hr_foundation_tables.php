<?php

use Database\Seeders\HrFoundationPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_profiles', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('emergency_name')->nullable();
            $table->string('emergency_relationship')->nullable();
            $table->string('emergency_phone', 30)->nullable();
            $table->text('identity_number')->nullable();
            $table->text('tax_number')->nullable();
            $table->text('insurance_number')->nullable();
            $table->text('bank_name')->nullable();
            $table->text('bank_account')->nullable();
            $table->timestamps();
        });
        Schema::create('employee_assignments', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('position_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('effective_from')->index();
            $table->dateTime('effective_to')->nullable()->index();
            $table->string('reason', 500);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'effective_to']);
        });
        Schema::create('employee_contracts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('number', 100)->unique();
            $table->string('type', 100);
            $table->date('starts_on')->index();
            $table->date('ends_on')->nullable()->index();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('employee_files', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('file_name');
            $table->string('file_path');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('document_categories', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 100)->unique();
            $table->timestamps();
        });
        Schema::create('documents', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('code', 100)->unique();
            $table->foreignId('category_id')->nullable()->constrained('document_categories')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('archived_at')->nullable()->index();
            $table->softDeletes();
            $table->timestamps();
            $table->index('created_at');
        });
        Schema::create('document_versions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('title')->index();
            $table->text('content')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->json('audience');
            $table->boolean('requires_acknowledgement')->default(false);
            $table->date('effective_from')->index();
            $table->date('effective_to')->nullable()->index();
            $table->date('due_on')->nullable()->index();
            $table->dateTime('published_at')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['document_id', 'number']);
            $table->index(['requires_acknowledgement', 'due_on']);
        });
        Schema::create('document_recipients', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('document_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('notification_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('opened_at')->nullable();
            $table->dateTime('acknowledged_at')->nullable();
            $table->timestamps();
            $table->unique(['document_version_id', 'employee_id'], 'document_recipient_unique');
            $table->index(['document_version_id', 'acknowledged_at'], 'document_ack_status_index');
        });
        Schema::create('announcements', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('title')->index();
            $table->text('body');
            $table->string('image_path')->nullable();
            $table->json('audience');
            $table->boolean('requires_acknowledgement')->default(false);
            $table->foreignId('document_version_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('draft')->index();
            $table->dateTime('scheduled_at')->nullable()->index();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'scheduled_at']);
            $table->index('created_at');
        });
        Schema::create('announcement_recipients', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('notification_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('opened_at')->nullable();
            $table->dateTime('acknowledged_at')->nullable();
            $table->dateTime('snoozed_until')->nullable()->index();
            $table->timestamps();
            $table->unique(['announcement_id', 'employee_id'], 'announcement_recipient_unique');
            $table->index(['announcement_id', 'acknowledged_at'], 'announcement_ack_status_index');
        });
        Schema::create('hr_reminder_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('event_key')->unique();
            $table->foreignId('notification_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
        (new HrFoundationPermissionsSeeder)->run();
    }

    public function down(): void
    {
        foreach (['hr_reminder_events', 'announcement_recipients', 'announcements', 'document_recipients', 'document_versions', 'documents', 'document_categories', 'employee_files', 'employee_contracts', 'employee_assignments', 'employee_profiles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
