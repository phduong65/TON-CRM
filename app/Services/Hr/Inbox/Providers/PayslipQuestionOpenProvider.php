<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\PayslipQuestion;
use App\Services\Hr\Inbox\HrInboxContext;

/**
 * Câu hỏi về phiếu lương chưa được trả lời quá N ngày. Chỉ người có quyền gửi phiếu lương thấy.
 * Mô tả không chứa số tiền và không chép nội dung câu hỏi.
 */
class PayslipQuestionOpenProvider extends AbstractProvider
{
    protected string $type = 'payslip_question_open';

    protected string $label = 'Câu hỏi phiếu lương chưa trả lời';

    protected string $category = 'payroll';

    protected array $params = ['days' => 2];

    protected array $rules = ['days' => ['label' => 'Nhắc khi câu hỏi chưa trả lời quá (ngày)', 'rules' => 'integer|min:0|max:30']];

    public function collect(HrInboxContext $ctx): iterable
    {
        if (! $ctx->user->can('send-payslips')) {
            return;
        }
        $cutoff = $ctx->today->subDays((int) $ctx->param('days', 2))->endOfDay();
        $questions = PayslipQuestion::query()->where('status', 'open')->where('created_at', '<=', $cutoff)
            ->whereHas('payslip', fn ($q) => $q->whereNull('revoked_at')->whereNotNull('payroll_line_id'))
            ->with(['employee:id,code,name,team_id,branch_id', 'employee.team:id,name', 'employee.branch:id,name', 'payslip:id,period_id', 'payslip.period:id,branch_id,period_start'])
            ->when($ctx->branchIds !== null, fn ($q) => $q->whereHas('payslip.period', fn ($p) => $p->whereIn('branch_id', $ctx->branchIds)))
            ->orderBy('id')->get();

        foreach ($questions as $q) {
            $month = $q->payslip?->period?->period_start?->format('m/Y');
            $days = (int) $ctx->today->diffInDays($q->created_at->startOfDay());

            yield $this->task("payslip_question:{$q->id}", 'action', 'Nhân viên hỏi về phiếu lương chưa được trả lời',
                "Câu hỏi về phiếu lương tháng {$month} đã chờ {$days} ngày.", 'Gửi ngày '.$q->created_at->format('d/m/Y'), $q->employee, null,
                ['payslips.show', ['payslip' => $q->payslip_id], 'Trả lời', 'send-payslips'], null, null,
                $q->payslip?->period?->branch_id ? (int) $q->payslip->period->branch_id : null);
        }
    }
}
