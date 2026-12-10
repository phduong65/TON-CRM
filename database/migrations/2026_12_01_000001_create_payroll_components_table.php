<?php

use Database\Seeders\PayrollComponentSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete(); // null = mọi chi nhánh
            $table->unsignedBigInteger('branch_key')->default(0); // = branch_id ?? 0, để unique không vướng NULL
            $table->string('code', 50);
            $table->string('name', 150);
            $table->string('group', 20); // allowance|kpi|bonus|deduction
            $table->string('calc_type', 30); // fixed_monthly|per_workday|prorated|full_if_threshold|pct_insured_salary|manual_monthly
            $table->string('day_basis', 10)->default('worked'); // worked|paid
            $table->decimal('default_amount', 15, 2)->default(0);
            $table->decimal('rate', 7, 4)->nullable();
            $table->decimal('attendance_threshold_pct', 5, 2)->nullable();
            $table->boolean('prorate_partial_month')->default(true);
            $table->boolean('is_taxable')->default(false);
            $table->decimal('tax_exempt_cap', 15, 2)->nullable();
            $table->boolean('counts_for_insurance')->default(false);
            $table->boolean('show_on_payslip')->default(true);
            $table->json('contract_aliases')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['branch_key', 'code']);
            $table->index(['group', 'is_active']);
        });

        (new PayrollComponentSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_components');
    }
};
