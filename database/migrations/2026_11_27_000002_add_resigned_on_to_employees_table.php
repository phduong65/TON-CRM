<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->date('resigned_on')->nullable()->after('joined_at');
            $table->index('resigned_on');
        });

        // LƯU Ý: ngày backfill chỉ mang tính xấp xỉ — lấy theo log "nghỉ việc" gần nhất,
        // nếu không có thì dùng ngày cập nhật cuối (updated_at) của bản ghi.
        DB::table('employees')->where('is_active', false)->whereNull('resigned_on')
            ->orderBy('id')->chunkById(200, function ($employees) {
                foreach ($employees as $employee) {
                    $logAt = DB::table('activity_log')
                        ->where('subject_type', \App\Models\Employee::class)
                        ->where('subject_id', $employee->id)
                        ->where(function ($q) {
                            $q->where('description', 'resigned_employee')
                                ->orWhere('description', 'like', 'Đánh dấu nghỉ việc%');
                        })
                        ->orderByDesc('created_at')->orderByDesc('id')
                        ->value('created_at');
                    $date = $logAt ?: $employee->updated_at;
                    DB::table('employees')->where('id', $employee->id)->update([
                        'resigned_on' => $date ? substr((string) $date, 0, 10) : now()->toDateString(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropIndex(['resigned_on']);
            $table->dropColumn('resigned_on');
        });
    }
};
