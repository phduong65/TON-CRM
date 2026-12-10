<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\PayrollBranchSetting;
use App\Models\PayrollStaffingSheet;
use App\Services\Hr\Inbox\HrInboxContext;

/**
 * Cơ cấu nhân sự tháng này/tháng tới chưa lập hoặc chưa duyệt khi sắp (hoặc đã) đến hạn chốt.
 * Hạn chốt lấy từ due_on của bản cơ cấu, nếu chưa có thì từ "ngày chốt định biên" của chi nhánh.
 * Chỉ người có quyền xem cơ cấu nhân sự mới thấy. Mô tả không chứa số tiền.
 */
class StaffingSheetPendingProvider extends AbstractProvider
{
    protected string $type = 'staffing_sheet_pending';

    protected string $label = 'Cơ cấu nhân sự tháng chưa duyệt';

    protected string $category = 'payroll';

    protected array $params = ['days' => 5];

    protected array $rules = ['days' => ['label' => 'Nhắc trước hạn chốt (ngày)', 'rules' => 'integer|min:0|max:30']];

    public function collect(HrInboxContext $ctx): iterable
    {
        if (! $ctx->user->can('view-payroll-staffing')) {
            return;
        }
        $horizon = $ctx->today->addDays((int) $ctx->param('days', 5))->toDateString();
        $months = [$ctx->today->startOfMonth(), $ctx->today->startOfMonth()->addMonthNoOverflow()];

        $branchIds = Employee::query()->whereIn('id', $ctx->employeeIds)->where('is_active', true)->distinct()->pluck('branch_id')->filter()->all();
        if ($branchIds === []) {
            return;
        }
        $branches = Branch::query()->whereIn('id', $branchIds)->get(['id', 'name'])->keyBy('id');
        $settings = PayrollBranchSetting::query()->whereIn('branch_id', $branchIds)->pluck('staffing_due_day', 'branch_id');
        $sheets = PayrollStaffingSheet::query()->whereIn('branch_id', $branchIds)
            ->where('period_start', '>=', $months[0]->toDateString())->where('period_start', '<=', $months[1]->toDateString())
            ->get(['id', 'branch_id', 'period_start', 'status', 'due_on'])
            ->keyBy(fn ($s) => $s->branch_id.'|'.$s->period_start->format('Y-m'));

        foreach ($branches as $branch) {
            foreach ($months as $month) {
                $sheet = $sheets->get($branch->id.'|'.$month->format('Y-m'));
                if ($sheet?->isApproved()) {
                    continue;
                }
                $dueDay = $settings->get($branch->id);
                $due = $sheet?->due_on?->toDateString() ?? ($dueDay ? $month->day(min((int) $dueDay, $month->daysInMonth))->toDateString() : null);
                if ($due === null || $due > $horizon) {
                    continue;
                }
                $overdue = $due < $ctx->today->toDateString();
                $dueDate = $this->day($due);
                $state = $sheet ? 'chưa được duyệt' : 'chưa được lập';
                $action = $sheet
                    ? ['payroll-staffing.show', ['sheet' => $sheet->id], 'Mở cơ cấu', 'view-payroll-staffing']
                    : ['payroll-staffing.index', ['branch' => $branch->id], 'Lập cơ cấu', 'view-payroll-staffing'];

                yield $this->task("staffing_pending:{$branch->id}:{$month->format('Y-m')}", $overdue ? 'urgent' : 'action',
                    "{$branch->name}: cơ cấu nhân sự tháng {$month->format('m/Y')} {$state}",
                    $overdue ? "Đã quá hạn chốt {$dueDate->format('d/m/Y')}." : "Hạn chốt {$dueDate->format('d/m/Y')}.",
                    'Hạn chốt '.$dueDate->format('d/m/Y'), null, $dueDate, $action, null, null, (int) $branch->id, $branch->name);
            }
        }
    }
}
