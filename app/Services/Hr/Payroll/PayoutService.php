<?php

namespace App\Services\Hr\Payroll;

use App\Models\PayrollLine;
use App\Models\PayrollPayoutBatch;
use App\Models\PayrollPayoutLine;
use App\Models\PayrollPeriod;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bảng chi lương (M6d): lập lô chi theo kỳ đã duyệt, xuất file ngân hàng, đánh dấu đã chi, huỷ.
 *
 * BẤT BIẾN: một dòng lương chỉ nằm trong MỘT lô còn hiệu lực (kiểm trong service và bằng unique index active_line_key);
 * thông tin ngân hàng là ảnh chụp mã hoá lúc lập nên sửa hồ sơ sau đó không đổi lô; nhật ký chỉ ghi mã lô, số người, tổng tiền — không ghi số tài khoản.
 */
class PayoutService
{
    public const CODE_ATTEMPTS = 3;

    public function __construct(private readonly PayrollPeriodService $periods) {}

    // ---------------------------------------------------------------- ứng viên

    /**
     * Dòng lương chi được của kỳ (thực lĩnh > 0) kèm hình thức nhận, cảnh báo thiếu tài khoản và lô hiện đang giữ dòng đó.
     * Số query cố định (dòng + nhân viên + hồ sơ + lô giữ chỗ), không phụ thuộc số nhân viên.
     *
     * @return Collection<int, array{line: PayrollLine, method: string, has_account: bool, missing_account: bool, batch_code: ?string}>
     */
    public function candidates(PayrollPeriod $period): Collection
    {
        $lines = PayrollLine::query()->where('period_id', $period->id)->where('net', '>', 0)->with(['employee.hrProfile'])->orderBy('employee_code')->get();
        $held = PayrollPayoutLine::query()->whereIn('payroll_line_id', $lines->pluck('id'))->whereNotNull('active_line_key')
            ->join('payroll_payout_batches as b', 'b.id', '=', 'payroll_payout_lines.batch_id')
            ->pluck('b.code', 'payroll_payout_lines.payroll_line_id');

        return $lines->map(function (PayrollLine $line) use ($held) {
            $profile = $line->employee?->hrProfile;
            $hasAccount = trim((string) $profile?->bank_account) !== '';
            $method = $profile?->salary_payment_method ?: ($hasAccount ? 'bank' : 'cash');

            return ['line' => $line, 'method' => $method, 'has_account' => $hasAccount, 'missing_account' => $method === 'bank' && ! $hasAccount,
                'batch_code' => $held->get($line->id)];
        })->values();
    }

    /** Tiến độ chi của kỳ: số dòng cần chi, đã nằm trong lô còn hiệu lực, đã chi. @return array{payable: int, assigned: int, paid: int} */
    public function progress(PayrollPeriod $period): array
    {
        return $this->progressMany([$period->id])[$period->id];
    }

    /**
     * Tiến độ chi của nhiều kỳ bằng 2 query gộp (không phụ thuộc số kỳ, số nhân viên).
     *
     * @param  array<int, int>  $periodIds
     * @return array<int, array{payable: int, assigned: int, paid: int}> id kỳ => tiến độ
     */
    public function progressMany(array $periodIds): array
    {
        $payable = PayrollLine::query()->whereIn('period_id', $periodIds)->where('net', '>', 0)
            ->selectRaw('period_id, COUNT(*) as n')->groupBy('period_id')->pluck('n', 'period_id');
        $rows = PayrollPayoutLine::query()->join('payroll_payout_batches as b', 'b.id', '=', 'payroll_payout_lines.batch_id')
            ->whereIn('b.period_id', $periodIds)->whereIn('b.status', PayrollPayoutBatch::ACTIVE_STATUSES)
            ->selectRaw('b.period_id as period_id, b.status as status, COUNT(*) as n')->groupBy('b.period_id', 'b.status')->get();

        $out = [];
        foreach ($periodIds as $id) {
            $mine = $rows->where('period_id', $id);
            $out[$id] = ['payable' => (int) ($payable[$id] ?? 0), 'assigned' => (int) $mine->sum('n'), 'paid' => (int) $mine->where('status', 'paid')->sum('n')];
        }

        return $out;
    }

    // ---------------------------------------------------------------- lập lô

    /**
     * Lập lô chi cho các dòng lương đã chọn. Gọi hai lần liên tiếp với cùng dòng chỉ tạo một lô (lần sau bị chặn vì dòng đã có lô).
     *
     * @param  array<int, int>  $lineIds
     */
    public function create(PayrollPeriod $period, string $type, array $lineIds, User $actor): PayrollPayoutBatch
    {
        if (! array_key_exists($type, PayrollPayoutBatch::TYPES)) {
            throw ValidationException::withMessages(['type' => 'Hình thức chi không hợp lệ.']);
        }
        $lineIds = array_values(array_unique(array_map('intval', $lineIds)));
        if ($lineIds === []) {
            throw ValidationException::withMessages(['line_ids' => 'Hãy chọn ít nhất một nhân viên.']);
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn () => $this->createLocked($period, $type, $lineIds, $actor), 3);
            } catch (UniqueConstraintViolationException $e) {
                // Trùng mã lô hoặc trùng dòng giữ chỗ: thử lại; lần thử sau kiểm lại dòng đã có lô nên báo lỗi rõ ràng.
                if ($attempt >= self::CODE_ATTEMPTS) {
                    throw $e;
                }
            }
        }
    }

    private function createLocked(PayrollPeriod $period, string $type, array $lineIds, User $actor): PayrollPayoutBatch
    {
        $p = PayrollPeriod::query()->lockForUpdate()->findOrFail($period->id);
        if (! $p->isApproved()) {
            throw ValidationException::withMessages(['period_id' => 'Chỉ lập bảng chi lương khi bảng lương đã được duyệt.']);
        }
        $lines = PayrollLine::query()->where('period_id', $p->id)->whereIn('id', $lineIds)->where('net', '>', 0)->with(['employee.hrProfile'])->get();
        if ($lines->count() !== count($lineIds)) {
            throw ValidationException::withMessages(['line_ids' => 'Có dòng lương không thuộc kỳ này hoặc không có thực lĩnh dương.']);
        }
        $held = PayrollPayoutLine::query()->whereIn('payroll_line_id', $lineIds)->whereNotNull('active_line_key')->pluck('payroll_line_id');
        if ($held->isNotEmpty()) {
            $names = $lines->whereIn('id', $held)->map(fn ($l) => $l->employee_name ?: $l->employee_code)->take(5)->implode(', ');
            throw ValidationException::withMessages(['line_ids' => "Dòng lương đã nằm trong một bảng chi khác còn hiệu lực: {$names}."]);
        }
        if ($type === 'bank') {
            $missing = $lines->filter(fn ($l) => trim((string) $l->employee?->hrProfile?->bank_account) === '');
            if ($missing->isNotEmpty()) {
                $names = $missing->map(fn ($l) => $l->employee_name ?: $l->employee_code)->take(5)->implode(', ');
                throw ValidationException::withMessages(['line_ids' => "Thiếu số tài khoản, hãy chuyển sang tiền mặt hoặc bỏ ra khỏi lô: {$names}."]);
            }
        }

        $total = $lines->sum(fn (PayrollLine $l) => $l->money('net'));
        $batch = PayrollPayoutBatch::create([
            'period_id' => $p->id, 'branch_id' => $p->branch_id, 'code' => $this->nextCode($p), 'type' => $type, 'status' => 'draft',
            'total_amount' => $total, 'person_count' => $lines->count(), 'created_by' => $actor->id,
        ]);
        foreach ($lines as $line) {
            $profile = $line->employee?->hrProfile;
            $row = ['batch_id' => $batch->id, 'payroll_line_id' => $line->id, 'employee_id' => $line->employee_id, 'amount' => $line->money('net'),
                'active_line_key' => $line->id];
            if ($type === 'bank') {
                $account = trim((string) $profile->bank_account);
                $row += ['bank_name' => $profile->bank_name, 'bank_account' => $account, 'bank_account_last4' => mb_substr($account, -4),
                    'account_holder' => $profile->bank_account_holder, 'bank_branch' => $profile->bank_branch];
            }
            PayrollPayoutLine::create($row);
        }
        $this->log($batch, $actor, 'created_payout_batch');

        return $batch;
    }

    /** Mã lô kế tiếp trong tháng của kỳ: CL-YYYYMM-###. Phải gọi BÊN TRONG transaction; unique index là lớp chặn cuối. */
    public function nextCode(PayrollPeriod $period): string
    {
        $prefix = 'CL-'.$period->period_start->format('Ym').'-';
        $last = PayrollPayoutBatch::query()->where('code', 'like', $prefix.'%')->orderByDesc('code')->lockForUpdate()->value('code');
        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    // ---------------------------------------------------------------- vòng đời

    /**
     * THỨ TỰ KHOÁ THỐNG NHẤT: KỲ trước, LÔ sau (create, markExported, markPaid, void, received, reopen đều theo thứ tự này) nên không deadlock chéo
     * và không thể mở lại kỳ trong lúc một lô đang chuyển trạng thái. Mọi thao tác chạy trong DB::transaction(..., 3) để tự thử lại khi deadlock.
     *
     * @param  array<int, string>  $periodStatuses trạng thái kỳ được phép (kiểm SAU khi khoá kỳ)
     * @return array{0: PayrollPeriod, 1: PayrollPayoutBatch}
     */
    private function lockPeriodThenBatch(PayrollPayoutBatch $batch, array $periodStatuses, string $periodMessage): array
    {
        $period = PayrollPeriod::query()->lockForUpdate()->findOrFail($batch->period_id);
        if (! in_array($period->status, $periodStatuses, true)) {
            throw ValidationException::withMessages(['status' => $periodMessage]);
        }
        $locked = PayrollPayoutBatch::query()->lockForUpdate()->findOrFail($batch->id);

        return [$period, $locked];
    }

    /** Ghi nhận đã xuất file ngân hàng: nháp chuyển sang "đã xuất"; xuất lại lô đã xuất/đã chi giữ nguyên trạng thái. */
    public function markExported(PayrollPayoutBatch $batch, User $actor, string $template = 'generic'): PayrollPayoutBatch
    {
        return DB::transaction(function () use ($batch, $actor, $template) {
            [, $b] = $this->lockPeriodThenBatch($batch, ['approved', 'paid'], 'Bảng lương không còn ở trạng thái đã duyệt, không xuất file được.');
            if ($b->isVoid()) {
                throw ValidationException::withMessages(['status' => 'Bảng chi đã huỷ, không xuất file được.']);
            }
            if ($b->type !== 'bank') {
                throw ValidationException::withMessages(['type' => 'Chỉ xuất file ngân hàng cho bảng chi chuyển khoản.']);
            }
            $b->update(['status' => $b->isDraft() ? 'exported' : $b->status, 'bank_template' => $template, 'exported_at' => now(), 'exported_by' => $actor->id]);
            $this->log($b, $actor, 'exported_payout_batch');

            return $b;
        }, 3);
    }

    /** Đánh dấu cả lô đã chi. Khi mọi dòng lương có thực lĩnh dương của kỳ đều nằm trong lô đã chi thì kỳ chuyển sang "đã chi trả". */
    public function markPaid(PayrollPayoutBatch $batch, User $actor): PayrollPayoutBatch
    {
        return DB::transaction(function () use ($batch, $actor) {
            [$period, $b] = $this->lockPeriodThenBatch($batch, ['approved'], 'Chỉ đánh dấu đã chi khi bảng lương đang ở trạng thái đã duyệt.');
            if (! in_array($b->status, ['draft', 'exported'], true)) {
                throw ValidationException::withMessages(['status' => $b->isPaid() ? 'Bảng chi này đã được đánh dấu đã chi.' : 'Bảng chi đã huỷ, không thể đánh dấu đã chi.']);
            }
            $b->update(['status' => 'paid', 'paid_at' => now(), 'paid_by' => $actor->id]);
            if ($b->type === 'cash') {
                PayrollPayoutLine::query()->where('batch_id', $b->id)->whereNull('received_at')->update(['received_at' => now()]);
            }
            $this->log($b, $actor, 'paid_payout_batch');
            if ($this->allPaid($period)) {
                $this->periods->markPaid($period, $actor);
            }

            return $b;
        }, 3);
    }

    /** Huỷ lô nháp/đã xuất (lô đã chi thì không huỷ được); nhả các dòng lương để lập lại. */
    /**
     * @param  bool  $confirmed  người huỷ đã xác nhận ngân hàng chưa xử lý file. Trạng thái "đã xuất" được kiểm LẠI sau khi khoá,
     *                           vì người khác có thể xuất file giữa lúc request kiểm tra và lúc khoá lô.
     */
    public function void(PayrollPayoutBatch $batch, string $reason, User $actor, bool $confirmed = false): PayrollPayoutBatch
    {
        $reason = mb_substr(trim($reason), 0, 500);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Hãy nhập lý do huỷ.']);
        }

        return DB::transaction(function () use ($batch, $reason, $actor, $confirmed) {
            [, $b] = $this->lockPeriodThenBatch($batch, ['approved'], 'Chỉ huỷ bảng chi khi bảng lương đang ở trạng thái đã duyệt.');
            if ($b->status === 'exported' && ! $confirmed) {
                throw ValidationException::withMessages(['confirm_not_processed' => 'Hãy tick xác nhận ngân hàng chưa xử lý file này trước khi huỷ bảng chi đã xuất.']);
            }

            return $this->voidLocked($b, $reason, $actor);
        }, 3);
    }

    /** Huỷ mọi lô nháp của kỳ khi kỳ được mở lại (số liệu sẽ tính lại nên lô nháp không còn đúng). Gọi trong transaction của kỳ ĐÃ KHOÁ. */
    public function voidDraftBatches(PayrollPeriod $period, User $actor, string $reason): int
    {
        $drafts = PayrollPayoutBatch::query()->where('period_id', $period->id)->where('status', 'draft')->orderBy('id')->lockForUpdate()->get();
        foreach ($drafts as $draft) {
            $this->voidLocked($draft, $reason, $actor);
        }

        return $drafts->count();
    }

    /** $b đã được khoá bởi người gọi (kỳ rồi lô). */
    private function voidLocked(PayrollPayoutBatch $b, string $reason, User $actor): PayrollPayoutBatch
    {
        if (! $b->canVoid()) {
            throw ValidationException::withMessages(['status' => $b->isPaid() ? 'Bảng chi đã chi, không huỷ được.' : 'Bảng chi này đã huỷ.']);
        }
        $was = $b->status;
        $b->update(['status' => 'void', 'void_reason' => $reason, 'voided_at' => now(), 'voided_by' => $actor->id]);
        PayrollPayoutLine::query()->where('batch_id', $b->id)->update(['active_line_key' => null]);
        $this->log($b, $actor, 'voided_payout_batch', ['was_status' => $was]);

        return $b;
    }

    /** Tiền mặt: ghi nhận (hoặc bỏ ghi nhận) một người đã nhận. Lô đã chi thì không đổi nữa. */
    public function received(PayrollPayoutLine $line, bool $received, User $actor): PayrollPayoutLine
    {
        return DB::transaction(function () use ($line, $received, $actor) {
            $batchRef = PayrollPayoutBatch::query()->findOrFail($line->batch_id);
            [, $b] = $this->lockPeriodThenBatch($batchRef, ['approved', 'paid'], 'Bảng lương không còn ở trạng thái đã duyệt.');
            if ($b->type !== 'cash') {
                throw ValidationException::withMessages(['type' => 'Chỉ ghi nhận đã nhận với bảng chi tiền mặt.']);
            }
            if (! in_array($b->status, ['draft', 'exported'], true)) {
                throw ValidationException::withMessages(['status' => 'Bảng chi đã chi hoặc đã huỷ, không đổi được trạng thái nhận.']);
            }
            $l = PayrollPayoutLine::query()->lockForUpdate()->findOrFail($line->id);
            $l->update(['received_at' => $received ? ($l->received_at ?? now()) : null]);
            activity()->useLog('payroll')->performedOn($b)->causedBy($actor)
                ->withProperties(['batch_code' => $b->code, 'period_id' => $b->period_id, 'branch_id' => $b->branch_id, 'payout_line_id' => $l->id, 'received' => $received])
                ->log($received ? 'received_payout_line' : 'unreceived_payout_line');

            return $l;
        }, 3);
    }

    /** Mọi dòng lương có thực lĩnh dương của kỳ đều nằm trong lô đã chi? */
    private function allPaid(PayrollPeriod $period): bool
    {
        $paidLineIds = PayrollPayoutLine::query()->join('payroll_payout_batches as b', 'b.id', '=', 'payroll_payout_lines.batch_id')
            ->where('b.period_id', $period->id)->where('b.status', 'paid')->whereNotNull('payroll_payout_lines.payroll_line_id')->select('payroll_payout_lines.payroll_line_id');

        return ! PayrollLine::query()->where('period_id', $period->id)->where('net', '>', 0)->whereNotIn('id', $paidLineIds)->exists();
    }

    /** Nhật ký chỉ ghi mã lô, số người, tổng tiền (không ghi số tài khoản). */
    public function log(PayrollPayoutBatch $batch, User $actor, string $event, array $extra = []): void
    {
        activity()->useLog('payroll')->performedOn($batch)->causedBy($actor)->withProperties([
            'batch_code' => $batch->code, 'period_id' => $batch->period_id, 'branch_id' => $batch->branch_id, 'type' => $batch->type,
            'person_count' => $batch->person_count, 'total_amount' => $batch->total(),
        ] + $extra)->log($event);
    }
}
