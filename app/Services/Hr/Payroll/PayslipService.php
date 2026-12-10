<?php

namespace App\Services\Hr\Payroll;

use App\Mail\PayslipPublishedMail;
use App\Models\PayrollBranchSetting;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\PayslipQuestion;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** Phát phiếu lương, gửi email/thông báo, ghi nhận lượt xem và hỏi đáp. Số tiền luôn đọc từ dòng lương đã chốt. */
class PayslipService
{
    /** Sau số phút này một lượt "đang gửi" bị coi là đã chết và phiếu được gửi lại. */
    public const EMAIL_CLAIM_TTL_MINUTES = 10;

    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * Phát phiếu cho mọi dòng của kỳ đã duyệt. Idempotent: phiếu đang hiệu lực không bị phát lại; phiếu đã thu hồi (sau mở lại) phát lại với version+1.
     *
     * @return int số phiếu mới phát hoặc phát lại
     */
    public function publish(PayrollPeriod $period, User $actor): int
    {
        $published = DB::transaction(function () use ($period, $actor) {
            $p = PayrollPeriod::query()->lockForUpdate()->findOrFail($period->id);
            if (! $p->allowsPayslips()) {
                throw ValidationException::withMessages(['status' => 'Chỉ phát phiếu lương khi bảng lương đã được duyệt.']);
            }
            $days = (int) PayrollBranchSetting::forBranch((int) $p->branch_id)->payslip_question_days;
            $deadline = now()->addDays($days)->toDateString();
            $existing = Payslip::query()->where('period_id', $p->id)->get()->keyBy('payroll_line_id');
            $out = [];
            foreach ($p->lines()->get(['id', 'employee_id']) as $line) {
                $slip = $existing->get($line->id);
                if ($slip && ! $slip->isRevoked()) {
                    continue;
                }
                if ($slip) {
                    $slip->update(['version' => $slip->version + 1, 'revoked_at' => null, 'published_at' => now(), 'published_by' => $actor->id,
                        'emailed_at' => null, 'email_claimed_at' => null, 'email_error' => null, 'app_notified_at' => null, 'first_viewed_at' => null, 'last_viewed_at' => null,
                        'view_count' => 0, 'question_deadline' => $deadline]);
                } else {
                    $slip = Payslip::create(['payroll_line_id' => $line->id, 'period_id' => $p->id, 'employee_id' => $line->employee_id, 'version' => 1,
                        'published_at' => now(), 'published_by' => $actor->id, 'question_deadline' => $deadline]);
                }
                $out[] = $slip;
            }
            activity()->useLog('payroll')->performedOn($p)->causedBy($actor)
                ->withProperties(['period_id' => $p->id, 'branch_id' => $p->branch_id, 'published' => count($out)])->log('published_payslips');

            return $out;
        });

        foreach ($published as $slip) {
            try {
                $this->notifications->notifyPayslipPublished($slip);
                $slip->update(['app_notified_at' => now()]);
            } catch (\Throwable $e) {
                Log::error('Gửi thông báo phiếu lương thất bại', ['payslip_id' => $slip->id, 'error' => $e->getMessage()]);
            }
        }

        return count($published);
    }

    /**
     * Gửi email phiếu lương cho các phiếu chưa gửi. Khoá theo kỳ (bấm hai lần không chạy song song) và mỗi phiếu được "giành"
     * bằng email_claimed_at (cập nhật nguyên tử, lượt giành hết hạn sau EMAIL_CLAIM_TTL_MINUTES phút), còn emailed_at chỉ được đặt
     * khi gửi THÀNH CÔNG, nên không gửi trùng và lượt gửi lỗi/chết được gửi lại. Mỗi người try/catch riêng.
     *
     * @return array{sent: int, failed: int}
     */
    public function email(PayrollPeriod $period, User $actor): array
    {
        abort_unless($period->allowsPayslips(), 422, 'Chỉ gửi email khi bảng lương đã được duyệt.');
        $lock = Cache::lock('payslip-email:'.$period->id, 600);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['status' => 'Đang có một lượt gửi email cho kỳ này, vui lòng đợi lượt đó hoàn tất.']);
        }
        try {
            $include = (bool) PayrollBranchSetting::forBranch((int) $period->branch_id)->payslip_email_include_amounts;
            $sent = 0;
            $failed = 0;
            $ttl = now()->subMinutes(self::EMAIL_CLAIM_TTL_MINUTES);
            Payslip::query()->where('period_id', $period->id)->whereNull('revoked_at')->whereNull('emailed_at')->whereNotNull('payroll_line_id')
                ->where(fn ($q) => $q->whereNull('email_claimed_at')->orWhere('email_claimed_at', '<', $ttl))
                ->with(['employee.user:id,email', 'period', 'line'])->orderBy('id')->chunkById(50, function (Collection $slips) use ($include, $ttl, &$sent, &$failed) {
                    foreach ($slips as $slip) {
                        // Giành phiếu bằng email_claimed_at (nguyên tử); chỉ đặt emailed_at khi gửi THÀNH CÔNG. Lượt giành quá TTL được gửi lại.
                        $claimed = Payslip::query()->whereKey($slip->id)->whereNull('emailed_at')->whereNull('revoked_at')->whereNotNull('payroll_line_id')
                            ->where(fn ($q) => $q->whereNull('email_claimed_at')->orWhere('email_claimed_at', '<', $ttl))
                            ->update(['email_claimed_at' => now(), 'email_error' => null]);
                        if ($claimed !== 1) {
                            continue;
                        }
                        $email = $slip->employee?->user?->email ?: $slip->employee?->email;
                        try {
                            if (! $email) {
                                throw new \RuntimeException('Nhân viên chưa có email');
                            }
                            Mail::to($email)->send(new PayslipPublishedMail($slip, $include));
                            Payslip::query()->whereKey($slip->id)->update(['emailed_at' => now(), 'email_claimed_at' => null]);
                            $sent++;
                        } catch (\Throwable $e) {
                            Log::error('Gửi email phiếu lương thất bại', ['payslip_id' => $slip->id, 'error' => $e->getMessage()]);
                            Payslip::query()->whereKey($slip->id)->update(['email_claimed_at' => null, 'email_error' => mb_substr($e->getMessage(), 0, 300)]);
                            $failed++;
                        }
                    }
                });
        } finally {
            $lock->release();
        }
        activity()->useLog('payroll')->performedOn($period)->causedBy($actor)
            ->withProperties(['period_id' => $period->id, 'branch_id' => $period->branch_id, 'sent' => $sent, 'failed' => $failed])->log('emailed_payslips');

        return ['sent' => $sent, 'failed' => $failed];
    }

    /** Chỉ chính chủ mở phiếu mới được tính là "đã xem". */
    public function recordView(Payslip $payslip, User $viewer): void
    {
        if ($payslip->employee?->user_id === null || (int) $payslip->employee->user_id !== (int) $viewer->id) {
            return;
        }
        Payslip::query()->whereKey($payslip->id)->update([
            'first_viewed_at' => $payslip->first_viewed_at ?? now(), 'last_viewed_at' => now(), 'view_count' => DB::raw('view_count + 1'),
        ]);
    }

    public function ask(Payslip $payslip, string $body): PayslipQuestion
    {
        if (! $payslip->canAsk()) {
            throw ValidationException::withMessages(['body' => 'Phiếu lương này không còn nhận câu hỏi (đã quá hạn hoặc đã bị thu hồi).']);
        }
        $question = PayslipQuestion::create(['payslip_id' => $payslip->id, 'employee_id' => $payslip->employee_id, 'body' => trim($body), 'status' => 'open']);
        $branchId = (int) $payslip->period->branch_id;
        activity()->useLog('payroll')->performedOn($question)->causedBy(request()->user())
            ->withProperties(['payslip_id' => $payslip->id, 'question_id' => $question->id, 'branch_id' => $branchId])->log('asked_payslip_question');
        $this->notifications->notifyPayslipQuestion($question, $this->hrRecipients($branchId));

        return $question;
    }

    public function answer(PayslipQuestion $question, string $answer, User $actor): PayslipQuestion
    {
        $locked = DB::transaction(function () use ($question, $answer, $actor) {
            $q = PayslipQuestion::query()->lockForUpdate()->findOrFail($question->id);
            if ($q->status !== 'open') {
                throw ValidationException::withMessages(['answer' => 'Câu hỏi này đã được trả lời.']);
            }
            $slip = Payslip::query()->find($q->payslip_id);
            if (! $slip || $slip->isRevoked()) {
                throw ValidationException::withMessages(['answer' => 'Phiếu lương đã bị thu hồi nên không trả lời được.']);
            }
            $q->update(['answer' => trim($answer), 'status' => 'answered', 'answered_by' => $actor->id, 'answered_at' => now()]);
            activity()->useLog('payroll')->performedOn($q)->causedBy($actor)
                ->withProperties(['question_id' => $q->id, 'payslip_id' => $q->payslip_id])->log('answered_payslip_question');

            return $q;
        });
        $this->notifications->notifyPayslipAnswered($locked);

        return $locked;
    }

    /** Người có quyền gửi phiếu lương trong phạm vi chi nhánh. @return Collection<int, int> */
    public function hrRecipients(int $branchId): Collection
    {
        return User::permission('send-payslips')->with(['employee:id,user_id,branch_id', 'roles.permissions', 'permissions'])->get()
            ->filter(fn (User $u) => $u->can('manage-hr-all-branches') || ($u->can('view-hr-team') && (int) $u->employee?->branch_id === $branchId))
            ->pluck('id');
    }
}
