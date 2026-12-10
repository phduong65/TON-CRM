<?php

namespace App\Services\Reviews;

use App\Models\CustomerReviewEffect;
use Illuminate\Support\Facades\DB;

/**
 * Sổ đếm điểm đã dùng theo (NV, loại, business_date) để áp trần/ngày.
 *
 * Vì sao là bảng đếm: tính lại bằng SUM(effects) qua EXISTS/JOIN trên MySQL REPEATABLE READ vẫn đọc snapshot
 * (locking read ở câu ngoài không khoá bảng trong sub-query) nên request song song vượt trần. Dòng đếm là điểm
 * xếp hàng duy nhất đúng khoá của trần: lockUsed() = upsert + SELECT ... FOR UPDATE.
 *
 * NGỮ NGHĨA: used_points CHỈ TĂNG — không giảm khi huỷ review hay khiếu nại được chấp nhận
 * (điểm đã "tiêu" trong ngày vẫn tính vào trần). Có thể đổi sau.
 *
 * Chỉ dùng DB::table và chuỗi Y-m-d (Eloquent cast date trên SQLite lưu Y-m-d H:i:s làm so sánh sai).
 * Thứ tự khoá bắt buộc: review(scoring_key/insert) -> U(NV,loại,ngày) -> M(NV,tháng) -> insert phiếu/effect.
 */
class DailyCapLedger
{
    public const TABLE = 'customer_review_daily_usages';

    /** Tạo dòng đếm nếu chưa có rồi khoá và trả số điểm đã dùng. Phải gọi trong DB::transaction. */
    public function lockUsed(int $employeeId, string $kind, string $date): int
    {
        $now = now();
        // upsert (INSERT ... ON DUPLICATE KEY UPDATE) — không dùng insertOrIgnore (khoá S rồi nâng X → deadlock).
        DB::table(self::TABLE)->upsert(
            [['employee_id' => $employeeId, 'kind' => $kind, 'business_date' => $date, 'used_points' => 0, 'created_at' => $now, 'updated_at' => $now]],
            ['employee_id', 'kind', 'business_date'],
            ['updated_at']
        );

        return (int) DB::table(self::TABLE)
            ->where('employee_id', $employeeId)->where('kind', $kind)->where('business_date', $date)
            ->lockForUpdate()
            ->value('used_points');
    }

    public function add(int $employeeId, string $kind, string $date, int $points): void
    {
        DB::table(self::TABLE)
            ->where('employee_id', $employeeId)->where('kind', $kind)->where('business_date', $date)
            ->increment('used_points', $points, ['updated_at' => now()]);
    }

    /** Dựng lại dòng đếm từ effects (kể cả review đã huỷ/xoá mềm — ngữ nghĩa chỉ tăng). Chạy lại không cộng đôi. */
    public function rebuildFromEffects(): void
    {
        $totals = [];
        CustomerReviewEffect::query()
            ->with(['review' => fn ($q) => $q->withTrashed()])
            ->chunkById(500, function ($effects) use (&$totals) {
                foreach ($effects as $effect) {
                    if (! $effect->review) {
                        continue;
                    }
                    $date = $effect->review->business_date->toDateString();
                    $key = $effect->employee_id . '|' . $effect->kind . '|' . $date;
                    $totals[$key] = ($totals[$key] ?? 0) + abs((int) $effect->points);
                }
            });

        if ($totals === []) {
            return;
        }

        $now = now();
        $rows = [];
        foreach ($totals as $key => $used) {
            [$employeeId, $kind, $date] = explode('|', $key);
            $rows[] = ['employee_id' => (int) $employeeId, 'kind' => $kind, 'business_date' => $date, 'used_points' => $used, 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table(self::TABLE)->upsert($chunk, ['employee_id', 'kind', 'business_date'], ['used_points', 'updated_at']);
        }
    }
}
