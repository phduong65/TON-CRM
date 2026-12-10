<?php

namespace Tests\Feature\Reviews;

use App\Models\Appeal;
use App\Models\CustomerReview;
use App\Models\Penalty;
use App\Models\Reward;
use App\Models\User;
use App\Services\Reviews\CustomerReviewScoringService;
use App\Services\Reviews\DailyCapLedger;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PDOException;
use Spatie\Permission\Models\Permission;
use Throwable;

/**
 * Bảng đếm trần/ngày (DailyCapLedger) và retry giao dịch ingest.
 *
 * KHÔNG kiểm được trên SQLite: request song song thật, INSERT ... ON DUPLICATE KEY UPDATE của MySQL,
 * locking read / REPEATABLE READ, deadlock thật — cần thử tay trên MySQL staging.
 */
class CustomerReviewDailyLedgerTest extends ReviewTestCase
{
    private const TABLE = 'customer_review_daily_usages';

    private function usage(?int $employeeId = null, string $kind = 'penalty'): ?int
    {
        $row = DB::table(self::TABLE)->where('employee_id', $employeeId ?? $this->waiter->id)->where('kind', $kind)->first();

        return $row ? (int) $row->used_points : null;
    }

    private function usageRows(): int
    {
        return DB::table(self::TABLE)->count();
    }

    private function service(): CustomerReviewScoringService
    {
        return app(CustomerReviewScoringService::class);
    }

    private function pdo(int $errno, string $state): PDOException
    {
        $e = new PDOException('db error');
        $e->errorInfo = [$state, $errno, 'db error'];

        return $e;
    }

    /** Ném $make() trong $times lần đầu truy vấn INSERT vào bảng đếm; trả về bộ đếm số lần chạm. */
    private function failOnLedger(callable $make, int $times): object
    {
        $state = (object) ['hits' => 0];
        DB::beforeExecuting(function ($query) use ($make, $times, $state) {
            if (str_starts_with(strtolower(ltrim($query)), 'insert') && str_contains($query, self::TABLE)) {
                $state->hits++;
                if ($state->hits <= $times) {
                    throw $make();
                }
            }
        });

        return $state;
    }

    public function test_daily_usage_counter_is_source_of_truth(): void
    {
        $this->setting('review_daily_penalty_cap', 20);
        DB::table(self::TABLE)->insert([
            'employee_id' => $this->waiter->id, 'kind' => 'penalty', 'business_date' => now()->toDateString(),
            'used_points' => 20, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->signedPost($this->payload())->assertOk();

        $this->assertTrue($response->json('capped'));
        $this->assertSame([], $response->json('effects'));
        $this->assertSame(0, Penalty::count());
        $this->assertSame(20, $this->usage());
    }

    public function test_usage_accumulates_and_partial_apply_uses_remaining(): void
    {
        $this->setting('review_daily_penalty_cap', 15);

        $this->signedPost($this->payload())->assertOk();
        $this->assertSame(10, $this->usage());
        $second = $this->signedPost($this->payload())->assertOk();

        $this->assertSame(-5, $second->json('effects.0.points'));
        $this->assertTrue($second->json('capped'));
        $this->assertSame(15, $this->usage());
        $this->assertSame(1, $this->usageRows());
    }

    public function test_cap_follows_business_date_across_month_boundary(): void
    {
        $this->setting('review_daily_penalty_cap', 15);
        $tz = config('app.timezone');

        Carbon::setTestNow(Carbon::parse('2026-11-30 23:50:00', $tz));
        $this->signedPost($this->payload(['business_date' => '2026-11-30']))->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-12-01 00:30:00', $tz));
        $second = $this->signedPost($this->payload(['business_date' => '2026-11-30']))->assertOk();

        $this->assertSame(-5, $second->json('effects.0.points'));
        $this->assertSame(15, $this->usage());
        $this->assertSame(1, $this->usageRows());
        $months = DB::table('customer_review_effects')->orderBy('id')->pluck('month')->map(fn ($m) => (int) $m)->all();
        $this->assertSame([11, 12], $months);
        Carbon::setTestNow();
    }

    public function test_void_does_not_decrease_usage(): void
    {
        $review = CustomerReview::where('reference_code', $this->signedPost($this->payload())->json('reference'))->firstOrFail();
        $this->assertSame(10, $this->usage());

        $this->service()->void($review, $this->admin, 'x');

        $this->assertSame(10, $this->usage());
    }

    public function test_accepted_appeal_does_not_decrease_usage(): void
    {
        $user = User::factory()->create();
        $this->waiter->update(['user_id' => $user->id]);
        $this->signedPost($this->payload())->assertOk();
        $appeal = Appeal::create(['penalty_id' => Penalty::first()->id, 'appellant_id' => $user->id, 'reason' => 'x', 'status' => 'pending']);
        $reviewer = User::factory()->create();
        $reviewer->givePermissionTo(Permission::firstOrCreate(['name' => 'review-appeals']));

        $this->actingAs($reviewer)->post(route('appeals.accept', $appeal))->assertRedirect();

        $this->assertSame('revoked', Penalty::first()->status);
        $this->assertSame(10, $this->usage());
    }

    public function test_assign_counts_against_review_business_date(): void
    {
        $yesterday = now()->subDay()->toDateString();
        $review = CustomerReview::where('reference_code', $this->signedPost($this->payload(['served_by' => [], 'business_date' => $yesterday]))->json('reference'))->firstOrFail();
        $this->assertSame('unassigned', $review->status);

        $this->service()->assign($review, [$this->waiter->id], $this->admin);

        $row = DB::table(self::TABLE)->where('employee_id', $this->waiter->id)->first();
        $this->assertSame($yesterday, substr((string) $row->business_date, 0, 10));
        $this->assertSame(10, (int) $row->used_points);
        $this->assertSame(1, $this->usageRows());
    }

    public function test_usage_is_recorded_even_when_cap_is_zero_and_applies_once_cap_enabled(): void
    {
        $this->setting('review_daily_penalty_cap', 0);
        $this->signedPost($this->payload())->assertOk();
        $this->signedPost($this->payload())->assertOk();
        $this->assertSame(20, $this->usage());
        $this->assertSame(2, Penalty::count());

        $this->setting('review_daily_penalty_cap', 20);
        $third = $this->signedPost($this->payload())->assertOk();

        $this->assertTrue($third->json('capped'));
        $this->assertSame(2, Penalty::count());
    }

    public function test_reward_and_penalty_are_counted_separately(): void
    {
        $this->signedPost($this->payload())->assertOk();
        $this->signedPost($this->payload(['review' => ['rating' => 5, 'reason_category' => null, 'issue_tags' => []]]))->assertOk();

        $this->assertSame(10, $this->usage($this->waiter->id, 'penalty'));
        $this->assertSame(5, $this->usage($this->waiter->id, 'reward'));
    }

    // ----- retry -----

    public function test_retries_on_mysql_deadlock_query_exception(): void
    {
        $state = $this->failOnLedger(fn () => new QueryException('sqlite', 'insert into ' . self::TABLE, [], $this->pdo(1213, '40001')), 1);

        $result = $this->service()->ingest($this->payload());

        $this->assertSame('scored', $result['review']->status);
        $this->assertSame(2, $state->hits);
        $this->assertSame(1, Penalty::count());
        $this->assertSame(1, CustomerReview::count());
        $this->assertSame(10, $this->usage());
    }

    public function test_retries_on_deadlock_exception_but_not_on_lock_wait_timeout(): void
    {
        $this->failOnLedger(fn () => new DeadlockException('Deadlock found', 0, $this->pdo(1213, '40001')), 1);
        $result = $this->service()->ingest($this->payload());
        $this->assertSame('scored', $result['review']->status);
        $this->assertSame(1, Penalty::count());
    }

    public function test_lock_wait_timeout_is_not_retried(): void
    {
        $state = $this->failOnLedger(fn () => new DeadlockException('Lock wait timeout exceeded', 0, $this->pdo(1205, 'HY000')), 99);

        try {
            $this->service()->ingest($this->payload());
            $this->fail('Phải ném lỗi');
        } catch (DeadlockException) {
            $this->assertSame(1, $state->hits);
        }
        $this->assertSame(0, CustomerReview::count());
        $this->assertSame(0, Penalty::count());
    }

    public function test_retries_on_unique_constraint_violation(): void
    {
        $this->failOnLedger(fn () => new UniqueConstraintViolationException('sqlite', 'insert', [], $this->pdo(19, '23000')), 1);

        $result = $this->service()->ingest($this->payload());

        $this->assertSame('scored', $result['review']->status);
        $this->assertSame(1, Penalty::count());
    }

    public function test_other_integrity_errors_are_not_retried(): void
    {
        foreach ([[1452, 'FK'], [1048, 'NOT NULL']] as [$errno]) {
            $state = $this->failOnLedger(fn () => new QueryException('sqlite', 'insert into ' . self::TABLE, [], $this->pdo($errno, '23000')), 1);

            try {
                $this->service()->ingest($this->payload());
                $this->fail("Lỗi {$errno} phải được ném ra");
            } catch (QueryException $e) {
                $this->assertSame(1, $state->hits, "errno {$errno} không được retry");
            }
            $this->assertSame(0, CustomerReview::count());
        }
    }

    public function test_persistent_deadlock_stops_after_max_attempts_leaving_no_data(): void
    {
        $state = $this->failOnLedger(fn () => new QueryException('sqlite', 'insert into ' . self::TABLE, [], $this->pdo(1213, '40001')), 99);

        try {
            $this->service()->ingest($this->payload());
            $this->fail('Phải ném lỗi sau khi hết số lần thử');
        } catch (Throwable $e) {
            $this->assertInstanceOf(QueryException::class, $e);
        }

        $this->assertSame(5, $state->hits);
        $this->assertSame(0, CustomerReview::count());
        $this->assertSame(0, Penalty::count());
        $this->assertSame(0, $this->usageRows());
    }

    // ----- rebuild -----

    public function test_rebuild_counts_voided_and_soft_deleted_reviews_and_is_idempotent(): void
    {
        $voided = CustomerReview::where('reference_code', $this->signedPost($this->payload())->json('reference'))->firstOrFail();
        $this->service()->void($voided, $this->admin, 'x');
        $deleted = CustomerReview::where('reference_code', $this->signedPost($this->payload())->json('reference'))->firstOrFail();
        $deleted->delete();
        $this->signedPost($this->payload(['review' => ['rating' => 5, 'reason_category' => null, 'issue_tags' => []]]))->assertOk();
        $this->assertSame(1, Reward::count());

        DB::table(self::TABLE)->delete();
        $ledger = new DailyCapLedger();
        $ledger->rebuildFromEffects();
        $ledger->rebuildFromEffects();

        $this->assertSame(20, $this->usage($this->waiter->id, 'penalty'));
        $this->assertSame(5, $this->usage($this->waiter->id, 'reward'));
        $this->assertSame(2, $this->usageRows());
    }

    public function test_rebuild_on_empty_effects_is_safe(): void
    {
        (new DailyCapLedger())->rebuildFromEffects();

        $this->assertSame(0, $this->usageRows());
    }
}
