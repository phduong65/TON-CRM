<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\Branch;
use App\Models\PayrollStaffingLine;
use App\Models\PayrollStaffingSheet;
use App\Services\Hr\Inbox\HrInboxContext;

/**
 * Cơ cấu nhân sự có nhân viên đổi hợp đồng giữa tháng (chỉ lấy một hợp đồng, HR cần chỉnh tay). Mặc định TẮT.
 * Chỉ người có quyền xem cơ cấu nhân sự mới thấy. Mô tả không chứa số tiền.
 */
class ContractChangedMidMonthProvider extends AbstractProvider
{
    protected string $type = 'contract_changed_mid_month';

    protected string $label = 'Nhân viên đổi hợp đồng giữa tháng';

    protected string $category = 'payroll';

    protected bool $enabled = false;

    public function collect(HrInboxContext $ctx): iterable
    {
        if (! $ctx->user->can('view-payroll-staffing')) {
            return;
        }
        $month = $ctx->today->startOfMonth();
        $sheets = PayrollStaffingSheet::query()->where('status', 'draft')->where('period_start', $month->toDateString())
            ->when($ctx->branchIds !== null, fn ($q) => $q->whereIn('branch_id', $ctx->branchIds))
            ->get(['id', 'branch_id']);
        if ($sheets->isEmpty()) {
            return;
        }
        $branches = Branch::query()->whereIn('id', $sheets->pluck('branch_id'))->get(['id', 'name'])->keyBy('id');
        $counts = PayrollStaffingLine::query()->whereIn('sheet_id', $sheets->pluck('id'))->get(['id', 'sheet_id', 'warnings'])
            ->filter(fn ($l) => $l->hasWarning('contract_changed_mid_month'))->groupBy('sheet_id')->map->count();

        foreach ($sheets as $sheet) {
            $n = $counts->get($sheet->id, 0);
            if ($n === 0) {
                continue;
            }
            $branch = $branches->get($sheet->branch_id);
            yield $this->task("contract_changed:{$sheet->id}", 'watch', ($branch?->name ?? 'Chi nhánh').": {$n} nhân viên đổi hợp đồng giữa tháng",
                'Cơ cấu chỉ lấy một hợp đồng cho mỗi người; cần kiểm tra và chỉnh tay nếu phải tính theo hai hợp đồng.', 'Cơ cấu tháng '.$month->format('m/Y'), null, null,
                ['payroll-staffing.show', ['sheet' => $sheet->id], 'Mở cơ cấu', 'view-payroll-staffing'], null, null, (int) $sheet->branch_id, $branch?->name);
        }
    }
}
