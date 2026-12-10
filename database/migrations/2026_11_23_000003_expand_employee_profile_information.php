<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_profiles', function (Blueprint $table) {
            $table->date('identity_issued_on')->nullable();
            $table->string('ethnicity', 100)->nullable();
            $table->string('hometown')->nullable();
            $table->string('education_level', 100)->nullable();
            $table->string('marital_status', 30)->nullable();
            $table->unsignedTinyInteger('dependents_count')->nullable();
            $table->unsignedTinyInteger('young_children_count')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employee_profiles', function (Blueprint $table) {
            $table->dropColumn(['identity_issued_on', 'ethnicity', 'hometown', 'education_level', 'marital_status', 'dependents_count', 'young_children_count']);
        });
    }
};
