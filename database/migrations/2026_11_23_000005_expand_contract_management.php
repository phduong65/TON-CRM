<?php

use Database\Seeders\ContractTemplateSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_templates', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('source_key')->nullable()->unique();
            $table->string('name');
            $table->string('employment_group', 20)->default('all');
            $table->json('type_codes');
            $table->json('team_ids')->nullable();
            $table->json('position_ids')->nullable();
            $table->longText('content');
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('contract_company_settings', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('branch_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('company_name');
            $table->string('address', 1000)->nullable();
            $table->string('tax_number', 100)->nullable();
            $table->string('representative')->nullable();
            $table->string('representative_title')->nullable();
            $table->timestamps();
        });
        Schema::table('employee_contracts', function (Blueprint $table) {
            $table->date('drafted_on')->nullable()->index();
            $table->date('signed_on')->nullable()->index();
            $table->string('position_title')->nullable();
            $table->string('department')->nullable();
            $table->decimal('base_salary', 15, 2)->default(0);
            $table->decimal('performance_salary', 15, 2)->default(0);
            $table->json('allowances')->nullable();
            $table->foreignId('template_id')->nullable()->constrained('contract_templates')->nullOnDelete();
            $table->longText('document_content')->nullable();
            $table->text('company_snapshot')->nullable();
            $table->date('terminated_on')->nullable()->index();
            $table->string('termination_reason', 500)->nullable();
            $table->foreignId('terminated_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::create('employee_contract_files', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('employee_contract_id')->constrained()->cascadeOnDelete();
            $table->string('file_path');
            $table->string('file_name');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        DB::table('employee_contracts')->whereNotNull('file_path')->orderBy('id')->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                DB::table('employee_contract_files')->insert(['employee_contract_id' => $row->id,
                    'file_path' => $row->file_path, 'file_name' => $row->file_name ?? 'hop-dong',
                    'uploaded_by' => $row->created_by, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        (new ContractTemplateSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_contract_files');
        Schema::table('employee_contracts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('template_id');
            $table->dropConstrainedForeignId('terminated_by');
            $table->dropColumn(['drafted_on', 'signed_on', 'position_title', 'department', 'base_salary', 'performance_salary', 'allowances', 'document_content', 'company_snapshot', 'terminated_on', 'termination_reason']);
        });
        Schema::dropIfExists('contract_company_settings');
        Schema::dropIfExists('contract_templates');
    }
};
