<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** NULL = chưa đủ tham số để ước tính chi phí (khác với 0 đồng). */
    public function up(): void
    {
        Schema::table('payroll_staffing_lines', function (Blueprint $table) {
            $table->decimal('estimated_employer_cost', 15, 2)->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        DB::table('payroll_staffing_lines')->whereNull('estimated_employer_cost')->update(['estimated_employer_cost' => 0]);
        Schema::table('payroll_staffing_lines', function (Blueprint $table) {
            $table->decimal('estimated_employer_cost', 15, 2)->default(0)->nullable(false)->change();
        });
    }
};
