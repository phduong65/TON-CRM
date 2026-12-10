<?php

namespace App\Services\Integrations;

use App\Jobs\SendPenaltyWebhook;
use App\Models\AttendanceLog;
use App\Models\CustomerReviewEffect;
use App\Models\Employee;
use App\Models\Penalty;
use App\Services\Reviews\ReviewSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;

/**
 * Báo phiếu phạt P-CRM đã có hiệu lực (status = approved) lên nhóm Zalo qua n8n (webhook ký HMAC).
 * Gắn vào model qua PenaltyObserver nên mọi đường duyệt (lẻ, hàng loạt, tự động đi trễ/về sớm, import)
 * đều được phủ mà không đụng transaction/khoá/trừ điểm của controller. Lỗi ở đây KHÔNG BAO GIỜ được ném ra ngoài.
 * Phiếu sinh từ tích hợp đánh giá khách bị loại trừ (luồng đó tự báo Zalo).
 */
class PenaltyWebhookNotifier
{
    public const EVENT_TYPE = 'penalty.applied';

    public function enabled(): bool
    {
        return trim((string) config('services.pcrm_penalty_webhook.url')) !== '';
    }

    /** Gọi từ observer khi phiếu vừa chuyển sang approved. Đẩy job SAU khi transaction ngoài cùng commit. */
    public function queue(Penalty $penalty): void
    {
        try {
            if (! $this->enabled()) {
                return;
            }
            $id = (int) $penalty->id;
            DB::afterCommit(function () use ($id) {
                try {
                    $fresh = Penalty::find($id);
                    if (! $fresh || $fresh->status !== 'approved' || $this->isFromReviewIntegration($fresh)) {
                        return;
                    }
                    // queue=sync: HTTP phải chạy SAU khi trả response, không chặn request duyệt phiếu.
                    if (config('queue.default') === 'sync') {
                        SendPenaltyWebhook::dispatchAfterResponse($id);
                    } else {
                        SendPenaltyWebhook::dispatch($id);
                    }
                } catch (\Throwable $e) {
                    Log::error('Penalty webhook: dispatch failed', ['penalty_id' => $id, 'error' => get_class($e)]);
                }
            });
        } catch (\Throwable $e) {
            Log::error('Penalty webhook: queue failed', ['error' => get_class($e)]);
        }
    }

    public function isFromReviewIntegration(Penalty $penalty): bool
    {
        if (CustomerReviewEffect::where('penalty_id', $penalty->id)->exists()) {
            return true;
        }
        $systemUserId = app(ReviewSettings::class)->get('integration_system_user_id');

        return $systemUserId !== null && (int) $systemUserId > 0 && (int) $penalty->created_by === (int) $systemUserId;
    }

    /** UUID ổn định theo (sự kiện, phiếu): retry/gửi lại luôn cùng event_id để n8n chống trùng. */
    public static function eventId(int $penaltyId): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'pcrm:' . self::EVENT_TYPE . ':' . $penaltyId)->toString();
    }

    public function sourceOf(Penalty $penalty): string
    {
        if (AttendanceLog::where('late_penalty_id', $penalty->id)->exists()) {
            return 'auto_late';
        }
        if (AttendanceLog::where('early_penalty_id', $penalty->id)->exists()) {
            return 'auto_early';
        }
        if (str_starts_with((string) $penalty->description, '[Import chấm công]')) {
            return 'import';
        }

        return 'manual';
    }

    /** @return array<string,mixed> */
    public function buildPayload(Penalty $penalty): array
    {
        $penalty->loadMissing(['violation.regulation', 'employee.team', 'employee.branch', 'members.employee.team']);
        $employee = $penalty->employee;
        $violation = $penalty->violation;

        $members = [];
        if ($employee) {
            $members[] = $this->memberRow($employee, (int) $penalty->total_points_deducted);
        }
        foreach ($penalty->members as $m) {
            if ($m->employee && $m->employee_id !== $penalty->employee_id) {
                $members[] = $this->memberRow($m->employee, (int) $m->points_deducted);
            }
        }

        $money = (float) $penalty->total_money_deducted;
        $note = trim((string) $penalty->description);

        return [
            'schema_version' => 1,
            'event_id'       => self::eventId((int) $penalty->id),
            'event_type'     => self::EVENT_TYPE,
            'occurred_at'    => ($penalty->approved_at ?? now())->copy()->utc()->toIso8601String(),
            'penalty'        => [
                'code'            => $penalty->code,
                'type'            => $penalty->members->isNotEmpty() ? 'responsible' : 'individual',
                'is_team'         => false,
                'source'          => $this->sourceOf($penalty),
                'violation_name'  => $violation?->name,
                'regulation_name' => $violation?->regulation?->name,
                'points_each'     => (int) $penalty->total_points_deducted,
                'money'           => $money > 0 ? $money : null,
                'note'            => $note === '' ? null : mb_substr($note, 0, 120),
                'complaint_url'   => $this->complaintUrl($penalty),
            ],
            'branch'  => $employee?->branch ? ['code' => $employee->branch->code, 'name' => $employee->branch->name] : null,
            'team'    => null,
            'members' => $members,
        ];
    }

    /** Link khiếu nại tuyệt đối, gốc theo config('app.url') (không phụ thuộc request/queue hiện tại). */
    private function complaintUrl(Penalty $penalty): string
    {
        // Chỉ trỏ tới trang Khiếu nại; nhân viên tự chọn phiếu cần khiếu nại.
        return rtrim((string) config('app.url'), '/') . route('appeals.index', [], false);
    }

    private function memberRow(Employee $employee, int $points): array
    {
        return [
            'employee_code' => $employee->code,
            'employee_name' => $employee->name,
            'team_name'     => $employee->team?->name,
            'points'        => $points,
        ];
    }

    /** @return array{0:string,1:array<string,string>} [rawBody, headers] */
    public function sign(string $rawBody, string $eventId, ?int $timestamp = null): array
    {
        $ts = (string) ($timestamp ?? time());
        $sig = hash_hmac('sha256', $ts . '.' . $rawBody, (string) config('services.pcrm_penalty_webhook.secret'));

        return [$rawBody, [
            'Content-Type'      => 'application/json',
            'X-Pcrm-Timestamp'  => $ts,
            'X-Pcrm-Signature'  => $sig,
            'X-Pcrm-Event-Id'   => $eventId,
        ]];
    }
}
