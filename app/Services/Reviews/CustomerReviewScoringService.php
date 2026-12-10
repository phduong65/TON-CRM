<?php

namespace App\Services\Reviews;

use App\Models\Branch;
use App\Models\CustomerReview;
use App\Models\CustomerReviewEffect;
use App\Models\Employee;
use App\Models\EmployeeScore;
use App\Models\IntegrationClient;
use App\Models\MonthlyEmployeeScore;
use App\Models\Penalty;
use App\Models\Reward;
use App\Models\RewardType;
use App\Models\Team;
use App\Models\User;
use App\Models\Violation;
use App\Services\NotificationService;
use Database\Seeders\ReviewIntegrationSeeder;
use DomainException;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Nhận đánh giá khách (từ n8n), quy lỗi và tính điểm. Quy tắc nghiệp vụ nằm ở đây (n8n chỉ chuyển tiếp).
 *
 * Điểm đi vào THÁNG HIỆN TẠI (đồng bộ logic hoàn điểm khi khiếu nại/thu hồi theo tháng approved_at).
 * Phiếu phạt/thưởng tạo sẵn `approved`, mỗi người MỘT phiếu riêng (không dùng penalty_members).
 * Sàn điểm 0 do MonthlyEmployeeScore::deduct() đảm bảo. Trần/ngày theo business_date, mỗi NV, mỗi loại.
 * (Trần <= 0 nghĩa là không giới hạn.)
 *
 * Logic ghi sổ nhân bản tối thiểu từ PenaltiesController/RewardsController (approve/revoke) —
 * các controller đó KHÔNG bị sửa ở MVP.
 */
class CustomerReviewScoringService
{
    private const MAX_ATTEMPTS = 5;

    public const REASON_LABELS = [
        'food'        => 'Đồ ăn',
        'drink'       => 'Đồ uống',
        'service'     => 'Phục vụ',
        'ambience'    => 'Không gian',
        'other'       => 'Khác',
        'unspecified' => 'Chưa rõ lý do',
        'no_scan'     => 'Không quét đánh giá',
        'good'        => 'Khách đánh giá tốt',
    ];

    public function __construct(
        private readonly ReviewSettings $settings,
        private readonly ReviewAttributionResolver $resolver,
        private readonly NotificationService $notifications,
        private readonly DailyCapLedger $ledger,
    ) {
    }

    // =====================================================================
    // ingest
    // =====================================================================

    /**
     * @param  array<string,mixed>  $payload  payload đã validate (hợp đồng 1.1 / 1.2)
     * @return array{review: CustomerReview, duplicate: bool, notify: bool, snapshots: array<int,array>}
     */
    public function ingest(array $payload, ?IntegrationClient $client = null): array
    {
        $existing = $this->findByEvent($payload);
        if ($existing) {
            return $this->duplicateResult($existing);
        }

        $attempt = 0;
        while (true) {
            $attempt++;
            try {
                $out = DB::transaction(fn () => $this->process($payload, $client));
                break;
            } catch (QueryException | DeadlockException $e) {
                if (! $this->isRetryable($e)) {
                    throw $e;
                }
                // Trùng event_id do request đồng thời → trả bản cũ. Trùng mã phiếu/mã review/scoring_key,
                // deadlock hoặc lỗi serialization → thử lại cả giao dịch (tối đa MAX_ATTEMPTS).
                if ($existing = $this->findByEvent($payload)) {
                    return $this->duplicateResult($existing);
                }
                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw $e;
                }
                usleep(random_int(20, 120) * 1000 * $attempt); // backoff ngẫu nhiên giảm va chạm lặp
            }
        }

        /** @var CustomerReview $review */
        $review = $out['review'];
        $this->notifyAfterCommit($out['penalties'], $out['rewards']);

        $review->load(['branch', 'effects.employee.team', 'effects.team', 'effects.penalty', 'effects.reward']);

        return [
            'review'    => $review,
            'duplicate' => false,
            'notify'    => $review->effects->contains(fn ($e) => $e->points !== 0),
            'snapshots' => $out['snapshots'],
        ];
    }

    /** @return array{review: CustomerReview, penalties: list<Penalty>, rewards: list<Reward>, snapshots: array<int,array>} */
    private function process(array $payload, ?IntegrationClient $client): array
    {
        $system = $this->systemUser();
        $reviewData = (array) ($payload['review'] ?? []);
        $branchCode = (string) ($payload['branch']['code'] ?? '');
        $branch = $branchCode === '' ? null : Branch::where('code', $branchCode)->first();

        $occurredAt = Carbon::parse($payload['occurred_at'])->setTimezone(config('app.timezone'));
        $businessDate = ! empty($payload['business_date']) ? (string) $payload['business_date'] : $occurredAt->toDateString();
        $sessionId = (string) ($payload['table_session']['id'] ?? '');
        $isNoScan = ($payload['event_type'] ?? '') === 'customer_review.no_scan' || ($reviewData['source'] ?? null) === 'no_scan';
        $rating = $isNoScan ? null : (isset($reviewData['rating']) ? (int) $reviewData['rating'] : null);
        $tags = array_values(array_filter((array) ($reviewData['issue_tags'] ?? []), 'is_string'));
        $servedBy = array_values(array_filter((array) ($payload['served_by'] ?? []), 'is_array'));
        $enabled = $this->settings->enabled();

        $sentiment = $this->sentimentFor($isNoScan, $rating);
        [$kind, $points] = $this->planFor($sentiment, $rating);
        // apply = ghi điểm; attribute = chỉ ghi nhận NV gắn với review (effect 0 điểm, phục vụ thưởng theo %); skip = bỏ qua.
        [$mode, $skipFlag, $kind, $points] = $this->decideMode($sentiment, $kind, $points);

        $reasonKey = match ($sentiment) {
            'bad'    => $this->resolver->effectiveReason($reviewData['reason_category'] ?? null, $tags),
            'no_scan' => 'no_scan',
            default  => $reviewData['reason_category'] ?? null,
        };

        $flags = [];
        if ($skipFlag !== null) {
            $flags[] = $skipFlag;
        }
        if (! empty($payload['integrity']['submitted_from_staff_session'])) {
            $flags[] = 'staff_session';
        }
        if (! $branch) {
            $flags[] = 'unknown_branch';
        }

        // Chỉ review good/bad khi tích hợp bật mới giữ scoring_key (mỗi phiên chỉ tính điểm một lượt).
        // no_scan dùng khoá riêng (...:no_scan) để chống trùng khi bật điểm no_scan mà không chặn review thật đến sau.
        $scoringKey = null;
        if ($enabled && in_array($sentiment, ['good', 'bad'], true)) {
            $scoringKey = $payload['source_system'] . ':' . $sessionId;
        } elseif ($enabled && $sentiment === 'no_scan' && $mode === 'apply' && $kind !== null && $points > 0) {
            $scoringKey = $payload['source_system'] . ':' . $sessionId . ':no_scan';
        }
        $status = CustomerReview::STATUS_RECORDED;
        // Đọc thường (KHÔNG FOR UPDATE: key chưa có sẽ khoá gap → 2 ingest song song deadlock). Chống trùng dựa vào
        // UNIQUE(scoring_key); lần retry sau lỗi unique sẽ thấy dòng mới và gán duplicate_session.
        if ($scoringKey && CustomerReview::withTrashed()->where('scoring_key', $scoringKey)->exists()) {
            $status = CustomerReview::STATUS_DUPLICATE_SESSION;
            $scoringKey = null;
            $flags[] = 'duplicate_session';
        }

        $review = CustomerReview::create([
            'reference_code'        => CustomerReview::nextReferenceCode(),
            'integration_client_id' => $client?->id,
            'source_system'         => (string) $payload['source_system'],
            'event_id'              => (string) $payload['event_id'],
            'external_session_id'   => $sessionId,
            'scoring_key'           => $scoringKey,
            'branch_id'             => $branch?->id,
            'branch_code_raw'       => $branchCode !== '' ? $branchCode : null,
            'source'                => (string) ($reviewData['source'] ?? ($isNoScan ? 'no_scan' : 'payment_qr')),
            'rating'                => $rating,
            'sentiment'             => $sentiment,
            'reason_category'       => $reasonKey,
            'issue_tags'            => $tags,
            'category_ratings'      => (array) ($reviewData['category_ratings'] ?? []),
            'comment'               => isset($reviewData['comment']) && $reviewData['comment'] !== '' ? mb_substr((string) $reviewData['comment'], 0, 500) : null,
            'table_label'           => $payload['table_session']['table_label'] ?? null,
            'occurred_at'           => $occurredAt,
            'business_date'         => $businessDate,
            'served_by_raw'         => $servedBy,
            'integrity_flags'       => $flags,
            'status'                => $status,
            'points_total'          => 0,
            'capped'                => false,
            'payload'               => $this->payloadWithoutComment($payload), // comment đã có cột riêng — không lưu hai lần
        ]);

        $penalties = [];
        $rewards = [];
        $snapshots = [];

        $shouldProcess = $mode === 'attribute' || ($mode === 'apply' && $kind !== null && $points > 0);
        if ($status !== CustomerReview::STATUS_DUPLICATE_SESSION && $enabled && $shouldProcess) {
            if ($kind === 'reward' && in_array('staff_session', $flags, true)) {
                // NV tự chấm đánh giá qua phiên đăng nhập của chính mình → không thưởng (và không tính vào % kỳ), giữ cờ để rà soát.
                $flags[] = 'reward_blocked_integrity';
            } else {
                // Neutral (chỉ ghi nhận để tính % kỳ) quy người như review tốt.
                $resolveAs = $sentiment === 'neutral' ? 'good' : $sentiment;
                $resolved = $this->resolver->resolve($branch, $resolveAs, $reasonKey, $servedBy, $occurredAt);
                if ($resolved['recipients'] === []) {
                    // Chỉ review thực sự cần điểm mới vào hàng chờ gán; ghi nhận-không-điểm thì giữ recorded.
                    $status = $mode === 'apply' ? CustomerReview::STATUS_UNASSIGNED : CustomerReview::STATUS_RECORDED;
                    $unknown = $this->unknownEmployeeCodes($servedBy);
                    if ($unknown !== []) {
                        $flags[] = 'unknown_employee_code';
                    }
                } else {
                    $applied = $this->applyEffects($review, $resolved['recipients'], $resolved['split'], $kind, $points, $reasonKey, $system, $penalties, $rewards, $snapshots, $mode === 'attribute');
                    $status = $applied['count'] > 0 ? CustomerReview::STATUS_SCORED : CustomerReview::STATUS_RECORDED;
                    $review->capped = $applied['capped'];
                    $review->points_total = $applied['total'];
                }
            }
        }

        $review->status = $status;
        $review->integrity_flags = array_values(array_unique($flags));
        $review->save();

        activity()->causedBy($system)->performedOn($review)->inLog('customer_review')
            ->withProperties([
                'event_id'     => $review->event_id,
                'reference'    => $review->reference_code,
                'branch'       => $branchCode,
                'sentiment'    => $sentiment,
                'rating'       => $rating,
                'reason'       => $reasonKey,
                'status'       => $status,
                'points_total' => $review->points_total,
                'capped'       => $review->capped,
                'flags'        => $review->integrity_flags,
            ])
            ->log('Nhận đánh giá khách ' . $review->reference_code . ' — ' . $sentiment . ' — ' . $status);

        return ['review' => $review, 'penalties' => $penalties, 'rewards' => $rewards, 'snapshots' => $snapshots];
    }

    // =====================================================================
    // assign / void
    // =====================================================================

    /**
     * Gán thủ công NV chịu điểm cho review `unassigned` (áp điểm như ingest). Gán lần 2 bị chặn.
     *
     * @param  list<int>  $employeeIds
     * @throws DomainException
     */
    public function assign(CustomerReview $review, array $employeeIds, User $actor, array $teamIds = []): CustomerReview
    {
        // Đụng mã phiếu PNL/RWD khi đồng thời (unique) hoặc deadlock: thử lại cả giao dịch như ingest(), dữ liệu rollback sạch.
        $attempt = 0;
        while (true) {
            $attempt++;
            try {
                $out = DB::transaction(fn () => $this->assignOnce($review, $employeeIds, $actor, $teamIds));
                break;
            } catch (QueryException | DeadlockException $e) {
                if (! $this->isRetryable($e)) {
                    throw $e;
                }
                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw new DomainException('Hệ thống đang bận, chưa gán được. Vui lòng thử lại sau ít giây.');
                }
                usleep(random_int(20, 120) * 1000 * $attempt);
            }
        }

        [$locked, $penalties, $rewards] = $out;
        $this->notifyAfterCommit($penalties, $rewards);

        return $locked->fresh(['effects']);
    }

    /** Đánh giá này có điểm để áp dụng (theo sentiment + cài đặt hiện tại) không — dùng để quyết định hiện nút Gán. */
    public function canApplyPoints(CustomerReview $review): bool
    {
        [$kind, $points] = $this->effectivePlan((string) $review->sentiment, $review->rating);

        return $kind !== null && $points > 0;
    }

    /**
     * Kế hoạch điểm có tính công tắc thưởng/phạt và chế độ thưởng theo %: những gì thực sự ghi điểm NGAY cho review này.
     *
     * @return array{0: ?string, 1: int}
     */
    private function effectivePlan(string $sentiment, ?int $rating): array
    {
        [$kind, $points] = $this->planFor($sentiment, $rating);
        [$mode, , $kind, $points] = $this->decideMode($sentiment, $kind, $points);

        return $mode === 'apply' ? [$kind, $points] : [null, 0];
    }

    /**
     * Quyết định cách xử lý theo công tắc thưởng/phạt và chế độ thưởng.
     *  - reward + tắt thưởng              → skip   (cờ reward_disabled)
     *  - reward + chế độ % (tuần/tháng)   → attribute (cờ reward_period_mode): không thưởng từng review
     *  - neutral + chế độ % + bật thưởng  → attribute (kind reward, 0 điểm): vẫn tính vào tổng review của NV
     *  - bad + tắt phạt                   → attribute (cờ penalty_disabled): vẫn ghi nhận NV để tính %, không phạt
     *  - no_scan + tắt phạt               → skip   (cờ penalty_disabled)
     *
     * @return array{0: string, 1: ?string, 2: ?string, 3: int} [mode, flag, kind, points]
     */
    private function decideMode(string $sentiment, ?string $kind, int $points): array
    {
        $percent = $this->settings->isPercentMode();

        if ($kind === 'reward') {
            if (! $this->settings->rewardEnabled()) {
                return ['skip', 'reward_disabled', $kind, $points];
            }
            if ($percent) {
                return ['attribute', 'reward_period_mode', 'reward', 0];
            }

            return ['apply', null, $kind, $points];
        }

        if ($kind === 'penalty') {
            if (! $this->settings->penaltyEnabled()) {
                return $sentiment === 'bad'
                    ? ['attribute', 'penalty_disabled', 'penalty', 0]
                    : ['skip', 'penalty_disabled', $kind, $points];
            }

            // Chế độ %: review xấu có điểm = 0 vẫn phải được ghi nhận NV (effect 0 điểm) để tính đủ tổng.
            if ($points <= 0 && $sentiment === 'bad' && $percent) {
                return ['attribute', null, 'penalty', 0];
            }

            return ['apply', null, $kind, $points];
        }

        if ($sentiment === 'neutral' && $percent && $this->settings->rewardEnabled()) {
            return ['attribute', null, 'reward', 0];
        }

        return ['apply', null, $kind, $points];
    }

    /** @return array{0: CustomerReview, 1: list<Penalty>, 2: list<Reward>} */
    private function assignOnce(CustomerReview $review, array $employeeIds, User $actor, array $teamIds): array
    {
        $out = (function () use ($review, $employeeIds, $actor, $teamIds) {
            $locked = CustomerReview::lockForUpdate()->findOrFail($review->id);
            if ($locked->status !== CustomerReview::STATUS_UNASSIGNED) {
                throw new DomainException('Chỉ gán được đánh giá đang ở trạng thái chưa quy lỗi.');
            }

            [$kind, $points] = $this->effectivePlan((string) $locked->sentiment, $locked->rating);
            if ($kind === null || $points <= 0) {
                throw new DomainException('Đánh giá này không có điểm để áp dụng.');
            }

            $teamIds = array_values(array_unique(array_map('intval', $teamIds)));
            if ($teamIds !== []) {
                if ($employeeIds !== [] || ! $locked->branch_id || ! $locked->branch || ! $locked->occurred_at) {
                    throw new DomainException('Không thể gán đội nhóm khi thiếu chi nhánh, thời điểm đánh giá hoặc chọn đồng thời nhân viên.');
                }
                $teams = Team::whereIn('id', $teamIds)->where('is_active', true)
                    ->where('branch_id', $locked->branch_id)->get();
                if ($teams->count() !== count($teamIds)) {
                    throw new DomainException('Có đội nhóm không hoạt động hoặc không thuộc chi nhánh của đánh giá.');
                }
                $recipientsOnShift = $this->resolver->onShiftMembers($locked->branch, $teamIds, $locked->occurred_at);
                $teamsWithMembers = collect($recipientsOnShift)->pluck('team_id')->unique()->all();
                if (array_diff($teamIds, $teamsWithMembers)) {
                    throw new DomainException('Có đội nhóm không có nhân viên đủ điều kiện đang trong ca tại thời điểm đánh giá.');
                }
                $employeeIds = collect($recipientsOnShift)->pluck('employee.id')->all();
            }
            $teamMode = (string) $this->settings->get('review_team_penalty_mode', 'each');
            if ($kind === 'penalty' && $teamMode === 'none' && ($teamIds !== [] || count($employeeIds) > 1)) {
                throw new DomainException('Cài đặt hiện không cho phép áp điểm phạt theo đội nhóm.');
            }
            $employeeIds = array_values(array_unique(array_map('intval', $employeeIds)));
            if ($employeeIds === []) {
                throw new DomainException('Không có nhân viên hợp lệ để gán.');
            }

            // Từ chối cả lệnh gán (không tạo phiếu nào) nếu có bất kỳ NV không hợp lệ — không bỏ qua âm thầm.
            $employees = Employee::with('user')->whereIn('id', $employeeIds)->orderBy('id')->get();
            if ($employees->count() !== count($employeeIds)) {
                throw new DomainException('Có nhân viên không tồn tại trong danh sách gán.');
            }
            foreach ($employees as $e) {
                if (! $e->is_active) {
                    throw new DomainException("Nhân viên {$e->name} ({$e->code}) đã ngừng hoạt động, không thể gán.");
                }
                if ($e->isExemptFromScoring()) {
                    throw new DomainException("Nhân viên {$e->name} ({$e->code}) thuộc diện miễn chấm điểm, không thể gán.");
                }
                if ($locked->branch_id !== null && (int) $e->branch_id !== (int) $locked->branch_id) {
                    throw new DomainException("Nhân viên {$e->name} ({$e->code}) không thuộc chi nhánh của đánh giá này, không thể gán.");
                }
            }

            $recipients = $employees->map(fn (Employee $e) => ['employee' => $e, 'team_id' => $e->team_id])->values()->all();
            $penalties = [];
            $rewards = [];
            $snapshots = [];
            $applied = $this->applyEffects($locked, $recipients, $teamMode === 'split', $kind, $points, (string) $locked->reason_category, $actor, $penalties, $rewards, $snapshots);

            $locked->status = $applied['count'] > 0 ? CustomerReview::STATUS_SCORED : CustomerReview::STATUS_RECORDED;
            $locked->capped = $applied['capped'];
            $locked->points_total = $applied['total'];
            $locked->save();

            activity()->causedBy($actor)->performedOn($locked)->inLog('customer_review')
                ->withProperties([
                    'event_id'     => $locked->event_id,
                    'reference'    => $locked->reference_code,
                    'employee_ids' => $employees->pluck('id')->all(),
                    'team_ids'     => $teamIds,
                    'points_total' => $locked->points_total,
                ])
                ->log('Gán nhân viên cho đánh giá ' . $locked->reference_code);

            return [$locked, $penalties, $rewards];
        })();

        return $out;
    }

    /**
     * Huỷ review: thu hồi mọi phiếu phạt/thưởng còn hiệu lực (y như revoke của controller, hoàn theo tháng approved_at).
     * Huỷ lần 2 bị từ chối.
     *
     * @throws DomainException
     */
    public function void(CustomerReview $review, User $actor, string $reason): CustomerReview
    {
        return DB::transaction(function () use ($review, $actor, $reason) {
            $locked = CustomerReview::lockForUpdate()->findOrFail($review->id);
            if ($locked->isVoided()) {
                throw new DomainException('Đánh giá này đã được huỷ trước đó.');
            }

            $reasonText = 'Huỷ đánh giá khách ' . $locked->reference_code . ': ' . $reason;

            foreach ($locked->effects()->orderBy('id')->get() as $effect) {
                if ($effect->penalty_id) {
                    $this->revokePenalty((int) $effect->penalty_id, $actor, $reasonText);
                }
                if ($effect->reward_id) {
                    $this->revokeReward((int) $effect->reward_id, $actor, $reasonText);
                }
            }

            $locked->status = CustomerReview::STATUS_VOIDED;
            $locked->voided_at = now();
            $locked->voided_by = $actor->id;
            $locked->void_reason = mb_substr($reason, 0, 500);
            $locked->save();

            activity()->causedBy($actor)->performedOn($locked)->inLog('customer_review')
                ->withProperties([
                    'event_id'  => $locked->event_id,
                    'reference' => $locked->reference_code,
                    'reason'    => $reason,
                ])
                ->log('Huỷ đánh giá khách ' . $locked->reference_code);

            return $locked;
        });
    }

    // =====================================================================
    // response
    // =====================================================================

    /** Body JSON 200 theo hợp đồng 1.2. */
    public function toResponse(CustomerReview $review, bool $duplicate, bool $notify, array $snapshots = []): array
    {
        $review->loadMissing(['branch', 'effects.employee.team', 'effects.team', 'effects.penalty', 'effects.reward']);

        $reason = $review->reason_category;

        return [
            'ok'              => true,
            'duplicate'       => $duplicate,
            'notify'          => $duplicate ? false : $notify,
            'reference'       => $review->reference_code,
            'status'          => $review->status,
            'branch'          => [
                'code' => $review->branch?->code ?? $review->branch_code_raw,
                'name' => $review->branch?->name ?? ($review->payload['branch']['name'] ?? null),
            ],
            'table_label'     => $review->table_label,
            'source'          => $review->source,
            'rating'          => $review->rating,
            'sentiment'       => $review->sentiment,
            'reason_category' => $reason,
            'reason_label'    => $reason !== null ? (self::REASON_LABELS[$reason] ?? $reason) : null,
            'capped'          => (bool) $review->capped,
            'effects'         => $review->effects->sortBy('id')->map(fn (CustomerReviewEffect $e) => $this->effectPayload($e, $snapshots[$e->id] ?? null))->values()->all(),
        ];
    }

    private function effectPayload(CustomerReviewEffect $effect, ?array $snapshot): array
    {
        if ($snapshot === null) {
            $monthly = MonthlyEmployeeScore::where('employee_id', $effect->employee_id)
                ->where('month', $effect->month)->where('year', $effect->year)->first();
            $snapshot = [
                'score_after'   => $monthly?->final_score,
                'surplus_after' => $monthly?->surplus_points,
                'zone'          => $monthly?->zone,
            ];
        }

        return [
            'employee_code' => $effect->employee?->code,
            'employee_name' => $effect->employee?->name,
            'team'          => $effect->team?->name ?? $effect->employee?->team?->name,
            'kind'          => $effect->kind,
            'points'        => $effect->points,
            'points_each'   => abs((int) $effect->points),
            'shift_name'    => $effect->shift_name,
            'score_after'   => $snapshot['score_after'],
            'surplus_after' => $snapshot['surplus_after'],
            'zone'          => $snapshot['zone'],
            'zone_label'    => $snapshot['zone'] ? MonthlyEmployeeScore::zoneLabel($snapshot['zone']) : null,
            'penalty_code'  => $effect->penalty?->code,
            'reward_code'   => $effect->reward?->code,
        ];
    }

    // =====================================================================
    // nội bộ
    // =====================================================================

    private function payloadWithoutComment(array $payload): array
    {
        unset($payload['review']['comment']);

        return $payload;
    }

    private function findByEvent(array $payload): ?CustomerReview
    {
        return CustomerReview::withTrashed()
            ->where('source_system', (string) ($payload['source_system'] ?? ''))
            ->where('event_id', (string) ($payload['event_id'] ?? ''))
            ->first();
    }

    private function duplicateResult(CustomerReview $review): array
    {
        $review->load(['branch', 'effects.employee.team', 'effects.team', 'effects.penalty', 'effects.reward']);

        return ['review' => $review, 'duplicate' => true, 'notify' => false, 'snapshots' => []];
    }

    /**
     * Retry khi: vi phạm unique (đụng mã phiếu/mã review/scoring_key/event_id), deadlock (SQLSTATE 40001 / MySQL 1213),
     * hoặc DeadlockException. KHÔNG retry: lock wait timeout (1205), FK (1452), NOT NULL (1048) và các lỗi khác.
     */
    private function isRetryable(Throwable $e): bool
    {
        if ($e instanceof UniqueConstraintViolationException) {
            return true;
        }
        if ($e instanceof DeadlockException) {
            return $this->errno($e) !== 1205;
        }

        $info = $e instanceof QueryException ? (array) $e->errorInfo : [];

        return (string) ($info[0] ?? '') === '40001' || (int) ($info[1] ?? 0) === 1213;
    }

    /** MySQL errno của lỗi hoặc lỗi gốc (duyệt chuỗi previous). */
    private function errno(Throwable $e): int
    {
        for ($cur = $e; $cur; $cur = $cur->getPrevious()) {
            $info = $cur->errorInfo ?? null;
            if (is_array($info) && isset($info[1])) {
                return (int) $info[1];
            }
        }

        return 0;
    }

    private function sentimentFor(bool $isNoScan, ?int $rating): string
    {
        if ($isNoScan) {
            return 'no_scan';
        }
        if ($rating === null) {
            return 'neutral';
        }
        if ($rating >= $this->settings->int('review_good_min_rating')) {
            return 'good';
        }
        if ($rating <= $this->settings->badMaxRating()) {
            return 'bad';
        }

        return 'neutral';
    }

    /** @return array{0: ?string, 1: int} [kind, points] */
    private function planFor(string $sentiment, ?int $rating = null): array
    {
        return match ($sentiment) {
            'good'    => ['reward', max(0, $this->settings->int('review_good_points'))],
            'bad'     => ['penalty', $this->settings->badPointsFor($rating)],
            'no_scan' => (string) $this->settings->get('review_no_scan_mode', 'none') === 'none'
                ? [null, 0]
                : ['penalty', max(0, $this->settings->int('review_no_scan_points'))],
            default   => [null, 0],
        };
    }

    public function systemUser(): User
    {
        $id = $this->settings->systemUserId();
        $user = $id ? User::find($id) : null;
        $user ??= User::where('email', ReviewIntegrationSeeder::SYSTEM_USER_EMAIL)->first();
        if (! $user) {
            throw new RuntimeException('Chưa có tài khoản hệ thống tích hợp — chạy ReviewIntegrationSeeder.');
        }

        return $user;
    }

    /** @return list<string> mã NV trong served_by không tồn tại */
    private function unknownEmployeeCodes(array $servedBy): array
    {
        $codes = array_values(array_unique(array_filter(array_map(fn ($e) => trim((string) ($e['employee_code'] ?? '')), $servedBy))));
        if ($codes === []) {
            return [];
        }

        return array_values(array_diff($codes, Employee::whereIn('code', $codes)->pluck('code')->all()));
    }

    /**
     * Áp điểm cho từng người nhận (mỗi người một phiếu). Gọi BÊN TRONG DB::transaction.
     * Trần/ngày dùng bảng đếm DailyCapLedger (chỉ tăng, không giảm khi huỷ/khiếu nại); khoá theo thứ tự
     * review -> U(NV,loại,business_date) -> M(NV,tháng của now()) -> phiếu/effect; người nhận sắp theo id tăng dần.
     *
     * @param  list<array{employee: Employee, team_id: ?int}>  $recipients
     * @param  list<Penalty>  $penalties  (out)
     * @param  list<Reward>  $rewards  (out)
     * @param  array<int,array>  $snapshots  (out) effect_id => [score_after, surplus_after, zone]
     * @return array{count: int, total: int, capped: bool}
     */
    private function applyEffects(
        CustomerReview $review,
        array $recipients,
        bool $split,
        string $kind,
        int $points,
        ?string $reasonKey,
        User $actor,
        array &$penalties,
        array &$rewards,
        array &$snapshots,
        bool $attributeOnly = false,
    ): array {
        if ($attributeOnly) {
            return $this->attributeEffects($review, $recipients, $kind);
        }

        $cap = $this->settings->int($kind === 'penalty' ? 'review_daily_penalty_cap' : 'review_daily_reward_cap');
        // Chế độ thưởng theo %: review bị trần ngày chặn hẳn vẫn phải được ghi nhận NV (effect 0 điểm) để tính đủ tổng review.
        $recordCapped = $this->settings->isPercentMode();
        $now = now();
        $month = (int) $now->month;
        $year = (int) $now->year;
        $businessDate = $review->business_date instanceof Carbon ? $review->business_date->toDateString() : (string) $review->business_date;

        usort($recipients, fn ($a, $b) => $a['employee']->id <=> $b['employee']->id);
        $shares = $this->shares($points, count($recipients), $split);

        $count = 0;
        $total = 0;
        $capped = false;

        foreach ($recipients as $i => $recipient) {
            /** @var Employee $employee */
            $employee = $recipient['employee'];
            $perPerson = $shares[$i];
            if ($perPerson <= 0) {
                if ($recordCapped) {
                    $this->createEffect($review, $employee, $recipient['team_id'], $kind, 0, null, null, $month, $year, $recipient['shift_name'] ?? null);
                }
                continue; // split: số người > điểm → người sau không bị tính
            }

            // Thứ tự khoá: review -> U(NV,loại,ngày) -> M(NV,tháng). U luôn chạy, kể cả khi trần <= 0,
            // để bật trần sau này vẫn thấy điểm đã dùng.
            $used = $this->ledger->lockUsed($employee->id, $kind, $businessDate);
            $apply = $cap > 0 ? min($perPerson, max(0, $cap - $used)) : $perPerson;
            if ($apply < $perPerson) {
                $capped = true;
            }
            if ($apply <= 0) {
                if ($recordCapped) {
                    $this->createEffect($review, $employee, $recipient['team_id'], $kind, 0, null, null, $month, $year, $recipient['shift_name'] ?? null);
                }
                continue;
            }

            $monthly = MonthlyEmployeeScore::ensureExists($employee->id, $month, $year);
            MonthlyEmployeeScore::lockForUpdate()->findOrFail($monthly->id);

            if ($kind === 'penalty') {
                $penalty = $this->createPenalty($review, $employee, $apply, (string) $reasonKey, $actor);
                $monthly->deduct($apply);
                $penalties[] = $penalty;
                $effect = $this->createEffect($review, $employee, $recipient['team_id'], 'penalty', -$apply, $penalty->id, null, $month, $year, $recipient['shift_name'] ?? null);
            } else {
                $reward = $this->createReward($review, $employee, $apply, $actor);
                $monthly->reward($apply);
                $rewards[] = $reward;
                $effect = $this->createEffect($review, $employee, $recipient['team_id'], 'reward', $apply, null, $reward->id, $month, $year, $recipient['shift_name'] ?? null);
            }

            $this->ledger->add($employee->id, $kind, $businessDate, $apply);

            $monthly->refresh();
            $snapshots[$effect->id] = [
                'score_after'   => (int) $monthly->final_score,
                'surplus_after' => (int) $monthly->surplus_points,
                'zone'          => $monthly->zone,
            ];

            $count++;
            $total += $effect->points;
        }

        return ['count' => $count, 'total' => $total, 'capped' => $capped];
    }

    /**
     * Chỉ ghi nhận NV gắn với review (effect 0 điểm, không phiếu, không trừ/cộng điểm, không đụng sổ trần ngày).
     * Nguồn dữ liệu cho thưởng theo % cuối kỳ (ReviewPeriodRewardService).
     *
     * @param  list<array{employee: Employee, team_id: ?int}>  $recipients
     * @return array{count: int, total: int, capped: bool}
     */
    private function attributeEffects(CustomerReview $review, array $recipients, string $kind): array
    {
        $now = now();
        usort($recipients, fn ($a, $b) => $a['employee']->id <=> $b['employee']->id);
        foreach ($recipients as $recipient) {
            $this->createEffect($review, $recipient['employee'], $recipient['team_id'], $kind, 0, null, null, (int) $now->month, (int) $now->year, $recipient['shift_name'] ?? null);
        }

        return ['count' => 0, 'total' => 0, 'capped' => false];
    }

    /**
     * Chia điểm cho $n người theo thứ tự ổn định (đã sắp theo id). Không split: mỗi người đủ $points.
     * Split: chia đều phần nguyên, phần dư dồn cho những người đầu → tổng LUÔN = $points;
     * nếu $n > $points thì chỉ $points người đầu nhận 1 điểm.
     *
     * @return list<int>
     */
    public function shares(int $points, int $n, bool $split): array
    {
        if ($n <= 0) {
            return [];
        }
        if (! $split || $n === 1) {
            return array_fill(0, $n, $points);
        }
        $base = intdiv($points, $n);
        $rem = $points % $n;
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = $base + ($i < $rem ? 1 : 0);
        }

        return $out;
    }

    private function createEffect(CustomerReview $review, Employee $employee, ?int $teamId, string $kind, int $points, ?int $penaltyId, ?int $rewardId, int $month, int $year, ?string $shiftName = null): CustomerReviewEffect
    {
        return CustomerReviewEffect::create([
            'customer_review_id' => $review->id,
            'employee_id'        => $employee->id,
            'team_id'            => $teamId,
            'kind'               => $kind,
            'points'             => $points,
            'penalty_id'         => $penaltyId,
            'reward_id'          => $rewardId,
            'month'              => $month,
            'year'               => $year,
            'shift_name'         => $shiftName,
        ]);
    }

    private function violationFor(string $reasonKey): Violation
    {
        $key = array_key_exists($reasonKey, ReviewIntegrationSeeder::VIOLATIONS) ? $reasonKey : 'unspecified';

        $violation = null;
        if ($id = $this->settings->violationIdFor($key)) {
            $violation = Violation::find($id);
        }
        $violation ??= Violation::where('name', ReviewIntegrationSeeder::VIOLATIONS[$key])->first();

        return $violation ?? throw new RuntimeException("Chưa có vi phạm hệ thống cho lý do '{$key}' — chạy ReviewIntegrationSeeder.");
    }

    private function rewardType(): RewardType
    {
        $type = null;
        if ($id = $this->settings->rewardTypeId('good')) {
            $type = RewardType::find($id);
        }
        $type ??= RewardType::where('name', ReviewIntegrationSeeder::REWARD_TYPES['good'])->first();

        return $type ?? throw new RuntimeException('Chưa có loại thưởng hệ thống cho đánh giá tốt — chạy ReviewIntegrationSeeder.');
    }

    private function describe(CustomerReview $review, string $reasonKey): string
    {
        return '[Tự động - Review khách] ' . $review->reference_code
            . ' – Bàn ' . ($review->table_label ?: '—')
            . ' – ' . (self::REASON_LABELS[$reasonKey] ?? $reasonKey);
    }

    private function createPenalty(CustomerReview $review, Employee $employee, int $points, string $reasonKey, User $actor): Penalty
    {
        $violation = $this->violationFor($reasonKey);

        $penalty = Penalty::create([
            'code'                  => Penalty::nextCode(), // đụng mã khi đồng thời → unique → ingest() thử lại tối đa 3 lần
            'created_by'            => $actor->id,
            'employee_id'           => $employee->id,
            'violation_id'          => $violation->id,
            'description'           => $this->describe($review, $reasonKey),
            'status'                => 'approved',
            'approved_by'           => $actor->id,
            'approved_at'           => now(),
            'total_points_deducted' => $points,
            'total_money_deducted'  => 0,
        ]);

        EmployeeScore::create([
            'employee_id'    => $employee->id,
            'points'         => -$points,
            'reason'         => 'Xử phạt: ' . $violation->name,
            'type'           => 'penalty',
            'reference_type' => Penalty::class,
            'reference_id'   => $penalty->id,
        ]);

        activity()->causedBy($actor)->performedOn($penalty)->inLog('penalty')
            ->withProperties([
                'code'            => $penalty->code,
                'employee_name'   => $employee->name,
                'employee_code'   => $employee->code,
                'violation'       => $violation->name,
                'points_deducted' => $points,
                'money_deducted'  => 0.0,
                'approved_by'     => $actor->name,
                'source'          => 'customer_review',
                'review'          => $review->reference_code,
                'event_id'        => $review->event_id,
            ])
            ->log('Duyệt phiếu phạt ' . $penalty->code . ' — Trừ ' . $points . ' điểm — NV: ' . $employee->name);

        $penalty->setRelation('violation', $violation);
        $penalty->setRelation('employee', $employee);

        return $penalty;
    }

    public function nextRewardCode(): string
    {
        $prefix = 'RWD-' . now()->format('Ym') . '-';
        $maxSeq = Reward::withTrashed()->where('code', 'like', $prefix . '%')->pluck('code')
            ->map(fn ($c) => (int) substr($c, strlen($prefix)))->max();

        return $prefix . str_pad((string) (($maxSeq ?? 0) + 1), 4, '0', STR_PAD_LEFT);
    }

    private function createReward(CustomerReview $review, Employee $employee, int $points, User $actor): Reward
    {
        $type = $this->rewardType();

        $reward = Reward::create([
            'code'                 => $this->nextRewardCode(),
            'target_type'          => 'individual',
            'target_id'            => null,
            'reward_type_id'       => $type->id,
            'employee_id'          => $employee->id,
            'description'          => $this->describe($review, 'good'),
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
                'source'      => 'customer_review',
                'review'      => $review->reference_code,
                'event_id'    => $review->event_id,
            ])
            ->log('Duyệt phiếu thưởng ' . $reward->code . ' — Cộng ' . $points . ' điểm — ' . $employee->name);

        $reward->setRelation('rewardType', $type);
        $reward->setRelation('employee', $employee);

        return $reward;
    }

    /** Nhân bản tối thiểu PenaltiesController::revoke (trong giao dịch của void()). */
    private function revokePenalty(int $penaltyId, User $actor, string $reason): void
    {
        $penalty = Penalty::with(['violation', 'employee'])->lockForUpdate()->find($penaltyId);
        if (! $penalty || $penalty->status !== 'approved') {
            return; // đã thu hồi (vd. qua khiếu nại) hoặc đã bị xoá
        }

        $penalty->update([
            'status'         => 'revoked',
            'revoked_by'     => $actor->id,
            'revoked_at'     => now(),
            'revoked_reason' => mb_substr($reason, 0, 500),
        ]);

        if ($penalty->total_points_deducted > 0) {
            EmployeeScore::create([
                'employee_id'    => $penalty->employee_id,
                'points'         => $penalty->total_points_deducted,
                'reason'         => 'Thu hồi xử phạt: ' . ($penalty->violation?->name ?? 'Vi phạm') . ' (' . $penalty->code . ')',
                'type'           => 'adjustment',
                'reference_type' => Penalty::class,
                'reference_id'   => $penalty->id,
            ]);
            MonthlyEmployeeScore::where('employee_id', $penalty->employee_id)
                ->where('month', $penalty->approved_at->month)->where('year', $penalty->approved_at->year)
                ->first()?->refundDeduction($penalty->total_points_deducted);
        }

        activity()->causedBy($actor)->performedOn($penalty)->inLog('penalty')
            ->withProperties([
                'code'            => $penalty->code,
                'employee_name'   => $penalty->employee?->name,
                'employee_code'   => $penalty->employee?->code,
                'violation'       => $penalty->violation?->name,
                'points_refunded' => $penalty->total_points_deducted,
                'revoked_by'      => $actor->name,
                'reason'          => $reason,
            ])
            ->log('Thu hồi phiếu phạt ' . $penalty->code . ' — Hoàn ' . $penalty->total_points_deducted . ' điểm — NV: ' . ($penalty->employee?->name ?? '—'));
    }

    /** Nhân bản tối thiểu RewardsController::revoke. */
    private function revokeReward(int $rewardId, User $actor, string $reason): void
    {
        $reward = Reward::with(['rewardType', 'employee'])->lockForUpdate()->find($rewardId);
        if (! $reward || $reward->status !== 'approved') {
            return;
        }

        $reward->update([
            'status'         => 'revoked',
            'revoked_by'     => $actor->id,
            'revoked_at'     => now(),
            'revoked_reason' => mb_substr($reason, 0, 500),
        ]);

        if ($reward->employee_id && $reward->total_points_awarded > 0) {
            EmployeeScore::create([
                'employee_id'    => $reward->employee_id,
                'points'         => -$reward->total_points_awarded,
                'reason'         => 'Thu hồi thưởng: ' . ($reward->rewardType?->name ?? 'Khen thưởng') . ' (' . $reward->code . ')',
                'type'           => 'adjustment',
                'reference_type' => Reward::class,
                'reference_id'   => $reward->id,
            ]);
            MonthlyEmployeeScore::where('employee_id', $reward->employee_id)
                ->where('month', $reward->approved_at->month)->where('year', $reward->approved_at->year)
                ->first()?->revokeReward($reward->total_points_awarded);
        }

        activity()->causedBy($actor)->performedOn($reward)->inLog('reward')
            ->withProperties([
                'code'       => $reward->code,
                'target'     => $reward->employee?->name,
                'points'     => $reward->total_points_awarded,
                'revoked_by' => $actor->name,
                'reason'     => $reason,
            ])
            ->log('Thu hồi phiếu thưởng ' . $reward->code . ' — Hoàn ' . $reward->total_points_awarded . ' điểm — ' . ($reward->employee?->name ?? '—'));
    }

    /** Sau commit: lỗi thông báo không được làm hỏng việc ghi điểm. */
    private function notifyAfterCommit(array $penalties, array $rewards): void
    {
        foreach ($penalties as $penalty) {
            try {
                $this->notifications->notifyPenaltyApproved($penalty);
            } catch (Throwable $e) {
                Log::warning('Review integration: notifyPenaltyApproved failed', ['penalty' => $penalty->code, 'error' => $e->getMessage()]);
            }
        }
        foreach ($rewards as $reward) {
            try {
                $this->notifications->notifyRewardApproved($reward);
            } catch (Throwable $e) {
                Log::warning('Review integration: notifyRewardApproved failed', ['reward' => $reward->code, 'error' => $e->getMessage()]);
            }
        }
    }
}
