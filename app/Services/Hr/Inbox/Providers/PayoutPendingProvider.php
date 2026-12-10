<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\PayrollBranchSetting;
use App\Models\PayrollLine;
use App\Models\PayrollPayoutBatch;
use App\Models\PayrollPayoutLine;
use App\Models\PayrollPeriod;
use App\Services\Hr\Inbox\HrInboxContext;

/**
 * Kỳ lương đã duyệt nhưng chưa lập bảng chi hoặc chưa chi hết, và đã quá ngày trả lương (cài đặt chi nhánh) hơn N ngày.
 * Chỉ người có quyền xem bảng chi lương thấy. Mô tả không chứa số tiền hay số tài khoản. Số query cố định (gộp theo kỳ, không theo nhân viên).
 */
class PayoutPendingProvider extends AbstractProvider
{
    protected string $type = 'payout_pending';

    protected string $label = 'Bảng lương đã duyệt chưa chi hết';

    protected string $category = 'payroll';

    protected array $params = ['days' => 0];

    protected array $rules = ['days' => ['label' => 'Nhắc khi quá ngày trả lương hơn (ngày)', 'rules' => 'integer|min:0|max:60']];

    public function collect(HrInboxContext $ctx): iterable
    {
        if (! $ctx->user->can('view-payouts')) {
            return;
        }
        $periods = PayrollPeriod::query()->with('branch:id,name')->where('status', 'approved')
            ->when($ctx->branchIds !== null, fn ($q) => $q->whereIn('branch_id', $ctx->branchIds))
            ->get(['id', 'branch_id', 'period_start', 'status']);
        if ($periods->isEmpty()) {
            return;
        }
        $payDays = PayrollBranchSetting::query()->whereIn('branch_id', $periods->pluck('branch_id'))->pluck('pay_day', 'branch_id');
        $ids = $periods->pluck('id')->all();
        $payable = PayrollLine::query()->whereIn('period_id', $ids)->where('net', '>', 0)->selectRaw('period_id, COUNT(*) as n')->groupBy('period_id')->pluck('n', 'period_id');
        $paid = PayrollPayoutLine::query()->join('payroll_payout_batches as b', 'b.id', '=', 'payroll_payout_lines.batch_id')
            ->whereIn('b.period_id', $ids)->where('b.status', 'paid')->selectRaw('b.period_id as period_id, COUNT(*) as n')->groupBy('b.period_id')->pluck('n', 'period_id');
        $started = PayrollPayoutBatch::query()->whereIn('period_id', $ids)->whereIn('status', PayrollPayoutBatch::ACTIVE_STATUSES)->distinct()->pluck('period_id')->flip();
        $days = (int) $ctx->param('days', 0);

        foreach ($periods as $p) {
            $payDay = $payDays->get($p->branch_id);
            $remaining = (int) ($payable[$p->id] ?? 0) - (int) ($paid[$p->id] ?? 0);
            if (! $payDay || $remaining <= 0) {
                continue;
            }
            $next = $p->period_start->copy()->addMonthNoOverflow();
            $due = $next->copy()->day(min((int) $payDay, $next->daysInMonth));
            $late = (int) $due->startOfDay()->diffInDays($ctx->today, false);
            if ($late <= $days) {
                continue;
            }
            $label = $p->period_start->format('m/Y');
            $name = $p->branch?->name ?? 'Chi nhánh';
            $note = $started->has($p->id) ? 'Đã có bảng chi nhưng chưa chi hết.' : 'Chưa lập bảng chi lương.';

            yield $this->task("payout_pending:{$p->id}", 'urgent', "{$name}: chưa chi hết lương tháng {$label}",
                "{$note} Còn {$remaining} nhân viên chưa được chi, đã quá ngày trả lương {$due->format('d/m/Y')} {$late} ngày.",
                'Hạn trả lương '.$due->format('d/m/Y'), null, $this->day($due->toDateString()),
                ['payouts.index', ['period' => $p->id], 'Lập bảng chi', 'view-payouts'], null, null, (int) $p->branch_id, $name);
        }
    }
}
