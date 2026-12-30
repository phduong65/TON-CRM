<?php

namespace Tests\Feature;

use App\Models\AssetAssignment;
use App\Models\AssetHandoverDocument;
use App\Services\Hr\Assets\AssetAccess;
use App\Services\Hr\Assets\AssetHandoverService;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/** Deadlock MySQL 1213 khi lập phiếu đầu tháng: callback giao dịch ngoài phải chạy lại được mà không để lại dấu vết lần hỏng. */
class BatchBAssetDeadlockRetryTest extends AssetTestCase
{
    public function test_handover_rerun_after_deadlock_creates_exactly_one_document(): void
    {
        $asset = $this->asset();
        $employee = $this->emp();

        // Dưới RefreshDatabase giao dịch ngoài đã lồng nên Laravel không tự retry: mô phỏng retry bằng savepoint
        // (cùng ngữ nghĩa: rollback phần đã ghi của lần hỏng rồi chạy lại cả callback).
        $service = new class(app(AssetAccess::class)) extends AssetHandoverService
        {
            public int $runs = 0;

            protected function runInTransaction(\Closure $callback): mixed
            {
                for ($attempt = 1; ; $attempt++) {
                    $this->runs++;
                    try {
                        return DB::transaction($callback);
                    } catch (QueryException|DeadlockException $e) {
                        if ($attempt >= 3 || ! str_contains($e->getMessage(), 'Deadlock found')) {
                            throw $e;
                        }
                    }
                }
            }
        };

        $creating = 0;
        AssetHandoverDocument::creating(function () use (&$creating) {
            if (++$creating === 1) {
                throw new QueryException('mysql', 'insert', [], new \PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'));
            }
        });

        $doc = $service->handover($this->hr, $employee, [$asset->id], ['issued_on' => '2026-11-10', 'condition_out' => 'Tốt']);

        $this->assertSame(2, $service->runs);
        $this->assertSame(1, AssetHandoverDocument::count());
        $this->assertSame('BG-202611-0001', $doc->doc_no);
        $this->assertSame(1, AssetAssignment::count());
        $this->assertSame('in_use', $asset->fresh()->status);
        $this->assertSame(1, Activity::where('description', 'asset_handover')->count());
    }

    public function test_service_wraps_outer_transaction_with_three_attempts(): void
    {
        $r = new \ReflectionMethod(AssetHandoverService::class, 'runInTransaction');
        $this->assertSame('runInTransaction', $r->getName());
        $this->assertStringContainsString('DB::transaction($callback, 3)', file_get_contents((new \ReflectionClass(AssetHandoverService::class))->getFileName()));
    }
}
