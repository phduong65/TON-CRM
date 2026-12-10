<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contract_templates', function (Blueprint $table) {
            $table->string('content_format', 10)->default('text')->after('content');
        });
        Schema::table('employee_contracts', function (Blueprint $table) {
            $table->string('document_format', 10)->default('text')->after('document_content');
            $table->string('working_hours')->nullable();
            $table->unsignedSmallInteger('probation_days')->nullable();
        });
        Schema::table('contract_company_settings', function (Blueprint $table) {
            $table->string('phone', 30)->nullable();
            $table->string('work_location')->nullable();
            $table->unsignedTinyInteger('pay_day')->nullable();
            $table->string('working_hours')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contract_company_settings', function (Blueprint $table) {
            $table->dropColumn(['phone', 'work_location', 'pay_day', 'working_hours']);
        });
        Schema::table('employee_contracts', function (Blueprint $table) {
            $table->dropColumn(['document_format', 'working_hours', 'probation_days']);
        });
        Schema::table('contract_templates', function (Blueprint $table) {
            $table->dropColumn('content_format');
        });
    }
};
