<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\Branch;
use App\Models\PayrollBranchSetting;
use App\Models\PayrollStaffingLine;
use App\Models\PayrollStaffingSheet;
use App\Services\Hr\Inbox\HrInboxContext;
use App\Services\Hr\Payroll\PayrollParameterResolver;
use App\Services\Hr\Payroll\StaffingSheetService;

/**
 * Lương đóng bảo hiểm trong cơ cấu tháng hiện tại thấp hơn lương tối thiểu vùng của chi nhánh.
 * Chỉ người có quyền xem cơ cấu nhân sự mới thấy. Mô tả không chứa số tiền.
 */
class InsuredBelowMinimumProvider extends AbstractProvider
{
    protected string $type = 'insured_below_minimum';

    protected string $label = 'Lương đóng bảo hiểm thấp hơn lương tối thiểu vùng';

    protected string $category = 'payroll';

    public function collect(HrInboxContext $ctx): iterable
    {
        if (! $ctx->user->can('view-payroll-staffing')) {
            return;
        }
        $month = $ctx->today->startOfMonth();
        $sheets = PayrollStaffingSheet::query()->where('period_start', $month->toDateString())
            ->when($ctx->branchIds !== null, fn ($q) => $q->whereIn('branch_id', $ctx->branchIds))
            ->get(['id', 'branch_id', 'period_start']);
        if ($sheets->isEmpty()) {
            return;
        }
        $service = app(StaffingSheetService::class);
        // Tra vùng lương và lương tối thiểu một lần cho mọi chi nhánh (không query trong vòng lặp).
        $branchIds = $sheets->pluck('branch_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $regions = PayrollBranchSetting::query()->whereIn('branch_id', $branchIds)->pluck('wage_region', 'branch_id');
        $params = app(PayrollParameterResolver::class)->resolveManyForBranches(['region.minimum_wage'], $branchIds, $month->toDateString());
        $branches = Branch::query()->whereIn('id', $sheets->pluck('branch_id'))->get(['id', 'name'])->keyBy('id');
        $lines = PayrollStaffingLine::query()->whereIn('sheet_id', $sheets->pluck('id'))->where('is_insured', true)->get(['id', 'sheet_id', 'insured_salary'])->groupBy('sheet_id');

        foreach ($sheets as $sheet) {
            $min = $service->regionWage($params[(int) $sheet->branch_id]['region.minimum_wage'] ?? null, $regions->get($sheet->branch_id) ?: null);
            if ($min === null) {
                continue;
            }
            $count = ($lines->get($sheet->id) ?? collect())->filter(fn ($l) => (int) round((float) $l->insured_salary) < $min)->count();
            if ($count === 0) {
                continue;
            }
            $branch = $branches->get($sheet->branch_id);
            yield $this->task("insured_below_min:{$sheet->id}:{$count}", 'urgent', ($branch?->name ?? 'Chi nhánh').": {$count} nhân viên có lương đóng bảo hiểm thấp hơn mức tối thiểu vùng",
                "Cơ cấu nhân sự tháng {$month->format('m/Y')}: cần kiểm tra lương đóng bảo hiểm.", 'Cơ cấu tháng '.$month->format('m/Y'), null, null,
                ['payroll-staffing.show', ['sheet' => $sheet->id], 'Mở cơ cấu', 'view-payroll-staffing'], null, null, (int) $sheet->branch_id, $branch?->name);
        }
    }
}
