<?php

namespace App\Services\Reviews;

use App\Models\CustomerReview;
use App\Models\CustomerReviewEffect;
use App\Models\CustomerReviewPeriodReward;
use App\Models\Employee;
use App\Models\EmployeeScore;
use App\Models\MonthlyEmployeeScore;
use App\Models\Reward;
use App\Models\RewardType;
use App\Models\User;
use App\Services\NotificationService;
use Database\Seeders\ReviewIntegrationSeeder;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Thưởng cuối kỳ theo % review tốt (chế độ review_reward_mode = percent_week | percent_month).
 *
 * Nguồn dữ liệu: customer_review_effects (NV gắn với review, kể cả effect 0 điểm do CustomerReviewScoringService ghi
 * khi ở chế độ %), chỉ tính review chưa huỷ/xoá mềm, có sao, business_date nằm trong kỳ. Tổng = số review khác nhau
 * gắn với NV; tốt = rating >= review_good_min_rating.
 *
 * Idempotent: customer_review_period_rewards unique(employee, loại kỳ, khoá kỳ) là chốt chống trùng cuối cùng. Mỗi NV một
 * giao dịch riêng, khoá M(NV,tháng hiện tại) nên các lần chạy song song cho cùng NV xếp hàng tuần tự; kiểm tra exists() chỉ để
 * bỏ qua sớm, nếu vẫn lọt thì INSERT sổ kỳ đụng unique → giao dịch rollback (không có thưởng mồ côi) và được coi là đã thưởng.
 * Kỳ chỉ được trao khi ngày bắt đầu >= review_percent_active_since (form cài đặt đặt mỗi lần chuyển sang/bật lại/đổi chế độ %),
 * để review đã được thưởng từng cái (per_review) hoặc ghi lúc chưa ở chế độ % không bị tính hai lần.
 * KHÔNG áp trần thưởng/ngày: thưởng kỳ không thuộc business_date nào nên trần/ngày không có nghĩa.
 */
class ReviewPeriodRewardService
{
    private const TZ_FALLBACK = 'Asia/Ho_Chi_Minh';
    private const MAX_ATTEMPTS = 3;

    public function __construct(
        private readonly ReviewSettings $settings,
        private readonly CustomerReviewScoringService $scoring,
        private readonly NotificationService $notifications,
    ) {
    }

    /** @return array{type: string, key: string, start: Carbon, end: Carbon} kỳ chứa $date (tuần ISO T2–CN hoặc tháng dương lịch) */
    public function periodFor(string $type, Carbon $date): array
    {
        $d = $date->copy()->setTimezone(config('app.timezone') ?: self::TZ_FALLBACK)->startOfDay();
        if ($type === 'week') {
            $start = $d->copy()->startOfWeek(Carbon::MONDAY);
            $end = $start->copy()->addDays(6);
            $key = $start->format('o') . '-W' . $start->format('W');
        } else {
            $start = $d->copy()->startOfMonth();
            $end = $d->copy()->endOfMonth()->startOfDay();
            $key = $start->format('Y-m');
        }

        return ['type' => $type, 'key' => $key, 'start' => $start, 'end' => $end];
    }

    /**
     * Thưởng cho một kỳ. @return array{awarded: int, skipped: int, evaluated: int, reason: ?string}
     * `reason` != null: không chạy (cài đặt không cho phép / kỳ chưa kết thúc).
     */
    public function run(string $type, Carbon $dateInPeriod): array
    {
        $result = ['awarded' => 0, 'skipped' => 0, 'evaluated' => 0, 'failed' => 0, 'reason' => null];

        if (! $this->settings->enabled()) {
            return array_replace($result, ['reason' => 'Tích hợp đánh giá khách đang tắt.']);
        }
        if (! $this->settings->rewardEnabled()) {
            return array_replace($result, ['reason' => 'Thưởng đang tắt.']);
        }
        $expected = $type === 'week' ? ReviewSettings::MODE_PERCENT_WEEK : ReviewSettings::MODE_PERCENT_MONTH;
        if ($this->settings->rewardMode() !== $expected) {
            return array_replace($result, ['reason' => "Chế độ thưởng hiện tại không phải {$expected}."]);
        }

        $period = $this->periodFor($type, $dateInPeriod);
        $today = now(config('app.timezone') ?: self::TZ_FALLBACK)->startOfDay();
        if ($period['end']->gte($today)) {
            return array_replace($result, ['reason' => 'Kỳ ' . $period['key'] . ' chưa kết thúc.']);
        }

        $since = $this->settings->percentActiveSince();
        if ($since !== null && $period['start']->toDateString() < $since) {
            Log::info('Review period reward: bỏ qua kỳ chuyển đổi chế độ', ['period' => $period['key'], 'active_since' => $since]);

            return array_replace($result, ['reason' => 'Kỳ ' . $period['key'] . ' bắt đầu trước ngày áp dụng chế độ % (' . $since . ') — bỏ qua kỳ chuyển đổi.']);
        }

        $points = max(0, $this->settings->int('review_percent_reward_points'));
        if ($points <= 0) {
            return array_replace($result, ['reason' => 'Điểm thưởng theo % bằng 0.']);
        }
        $minReviews = max(1, $this->settings->int('review_percent_min_reviews'));
        $threshold = min(100, max(1, $this->settings->int('review_percent_threshold')));
        $goodMin = $this->settings->int('review_good_min_rating');

        foreach ($this->statsByEmployee($period, $goodMin) as $employeeId => $stat) {
            $result['evaluated']++;
            if ($stat['total'] < $minReviews || $stat['good'] * 100 < $threshold * $stat['total']) {
                continue;
            }
            try {
                $reward = $this->awardOnce((int) $employeeId, $period, $stat, $points);
            } catch (Throwable $e) {
                $result['failed']++;
                Log::error('Review period reward: lỗi khi thưởng nhân viên', ['employee_id' => $employeeId, 'period' => $period['key'], 'error' => $e->getMessage()]);
                continue;
            }
            if ($reward) {
                $result['awarded']++;
                try {
                    $this->notifications->notifyRewardApproved($reward);
                } catch (Throwable $e) {
                    Log::warning('Review period reward: notifyRewardApproved failed', ['reward' => $reward->code, 'error' => $e->getMessage()]);
                }
            } else {
                $result['skipped']++;
            }
        }

        return $result;
    }

    /** @return array<int, array{good: int, total: int}> employee_id => số review tốt / tổng trong kỳ */
    public function statsByEmployee(array $period, int $goodMin): array
    {
        $rows = CustomerReviewEffect::query()
            ->join('customer_reviews as r', 'r.id', '=', 'customer_review_effects.customer_review_id')
            ->whereNull('r.deleted_at')
            ->where('r.status', '!=', CustomerReview::STATUS_VOIDED)
            ->whereNotNull('r.rating')
            ->whereDate('r.business_date', '>=', $period['start']->toDateString())
            ->whereDate('r.business_date', '<=', $period['end']->toDateString())
            ->select(['customer_review_effects.employee_id', 'r.id as review_id', 'r.rating'])
            ->distinct()
            ->orderBy('customer_review_effects.employee_id')
            ->get();

        $stats = [];
        foreach ($rows as $row) {
            $e = (int) $row->employee_id;
            $stats[$e] ??= ['good' => 0, 'total' => 0];
            $stats[$e]['total']++;
            if ((int) $row->rating >= $goodMin) {
                $stats[$e]['good']++;
            }
        }

        return $stats;
    }

    /** Tạo thưởng cho (NV, kỳ) đúng một lần. Trả null nếu đã thưởng/NV không đủ điều kiện. */
    private function awardOnce(int $employeeId, array $period, array $stat, int $points): ?Reward
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($employeeId, $period, $stat, $points) {
                    $employee = Employee::with('user')->find($employeeId);
                    if (! $employee || ! $employee->is_active || $employee->isExemptFromScoring()) {
                        return null;
                    }

                    $now = now();
                    $monthly = MonthlyEmployeeScore::ensureExists($employee->id, (int) $now->month, (int) $now->year);
                    MonthlyEmployeeScore::lockForUpdate()->findOrFail($monthly->id); // khoá tuần tự mọi lần chạy cho NV này

                    $exists = CustomerReviewPeriodReward::where('employee_id', $employee->id)
                        ->where('period_type', $period['type'])->where('period_key', $period['key'])->exists();
                    if ($exists) {
                        return null;
                    }

                    $system = $this->scoring->systemUser();
                    $reward = $this->createReward($employee, $period, $stat, $points, $system);
                    $monthly->reward($points);

                    CustomerReviewPeriodReward::create([
                        'employee_id'  => $employee->id,
                        'period_type'  => $period['type'],
                        'period_key'   => $period['key'],
                        'period_start' => $period['start']->toDateString(),
                        'period_end'   => $period['end']->toDateString(),
                        'good_count'   => $stat['good'],
                        'total_count'  => $stat['total'],
                        'points'       => $points,
                        'reward_id'    => $reward->id,
                    ]);

                    return $reward;
                });
            } catch (QueryException | DeadlockException $e) {
                if (! $this->isRetryable($e)) {
                    throw $e;
                }
                // Trùng mã phiếu thưởng (chạy song song) / trùng sổ kỳ / deadlock (1213, 40001): nếu sổ kỳ đã có thì coi như đã thưởng.
                $done = CustomerReviewPeriodReward::where('employee_id', $employeeId)
                    ->where('period_type', $period['type'])->where('period_key', $period['key'])->exists();
                if ($done) {
                    return null;
                }
                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw $e;
                }
                usleep(random_int(20, 120) * 1000 * $attempt);
            }
        }
    }

    private function isRetryable(Throwable $e): bool
    {
        if ($e instanceof UniqueConstraintViolationException || $e instanceof DeadlockException) {
            return true;
        }
        $info = $e instanceof QueryException ? (array) $e->errorInfo : [];

        return (string) ($info[0] ?? '') === '40001' || (int) ($info[1] ?? 0) === 1213;
    }

    private function rewardType(): RewardType
    {
        $type = null;
        if ($id = $this->settings->rewardTypeId('monthly_avg')) {
            $type = RewardType::find($id);
        }
        $type ??= RewardType::where('name', ReviewIntegrationSeeder::REWARD_TYPES['monthly_avg'])->first();

        return $type ?? throw new RuntimeException('Chưa có loại thưởng hệ thống monthly_avg — chạy ReviewIntegrationSeeder.');
    }

    private function createReward(Employee $employee, array $period, array $stat, int $points, User $actor): Reward
    {
        $type = $this->rewardType();
        $label = $period['type'] === 'week' ? 'tuần ' . $period['key'] : 'tháng ' . $period['key'];
        $percent = $stat['total'] > 0 ? round($stat['good'] * 100 / $stat['total'], 1) : 0;

        $reward = Reward::create([
            'code'                 => $this->scoring->nextRewardCode(),
            'target_type'          => 'individual',
            'target_id'            => null,
            'reward_type_id'       => $type->id,
            'employee_id'          => $employee->id,
            'description'          => "[Tự động - Review khách] Thưởng {$label}: {$stat['good']}/{$stat['total']} đánh giá tốt ({$percent}%)",
            'total_points_awarded' => $points,
            'status'               => 'approved',
            'created_by'           => $actor->id,
            'approved_by'          => $actor->id,
            'approved_at'          => now(),
        ]);

        EmployeeScore::create([
            'employee_id'    => $employee->id,
            'points'         => $points,
            'reason'         => 'Thưởng điểm: ' . $type->name,
            'type'           => 'reward',
            'reference_type' => Reward::class,
            'reference_id'   => $reward->id,
        ]);

        activity()->causedBy($actor)->performedOn($reward)->inLog('reward')
            ->withProperties([
                'code'        => $reward->code,
                'target'      => $employee->name,
                'reward_type' => $type->name,
                'points'      => $points,
                'approved_by' => $actor->name,
                'source'      => 'customer_review_period',
                'period'      => $period['type'] . ':' . $period['key'],
                'good'        => $stat['good'],
                'total'       => $stat['total'],
            ])
            ->log('Duyệt phiếu thưởng ' . $reward->code . ' — Cộng ' . $points . ' điểm — ' . $employee->name);

        $reward->setRelation('rewardType', $type);
        $reward->setRelation('employee', $employee);

        return $reward;
    }
}
