<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_review_daily_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('kind', 10); // penalty|reward
            $table->date('business_date');
            $table->unsignedInteger('used_points')->default(0);
            $table->timestamps();

            $table->unique(['employee_id', 'kind', 'business_date'], 'crdu_employee_kind_date_unique');
        });

        // Backfill từ effects hiện có — chỉ dùng DB::table (migration không phụ thuộc model). Tính cả review đã
        // huỷ/xoá mềm (không lọc deleted_at; ngữ nghĩa chỉ tăng). upsert ghi đè used_points → chạy lại không cộng đôi.
        $totals = [];
        $rows = DB::table('customer_review_effects as e')
            ->join('customer_reviews as r', 'r.id', '=', 'e.customer_review_id')
            ->select(['e.employee_id', 'e.kind', 'r.business_date', 'e.points'])
            ->get();
        foreach ($rows as $row) {
            $key = $row->employee_id . '|' . $row->kind . '|' . substr((string) $row->business_date, 0, 10);
            $totals[$key] = ($totals[$key] ?? 0) + abs((int) $row->points);
        }
        $now = now();
        $payload = [];
        foreach ($totals as $key => $used) {
            [$employeeId, $kind, $date] = explode('|', $key);
            $payload[] = ['employee_id' => (int) $employeeId, 'kind' => $kind, 'business_date' => $date, 'used_points' => $used, 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($payload, 500) as $chunk) {
            DB::table('customer_review_daily_usages')->upsert($chunk, ['employee_id', 'kind', 'business_date'], ['used_points', 'updated_at']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_review_daily_usages');
    }
};
