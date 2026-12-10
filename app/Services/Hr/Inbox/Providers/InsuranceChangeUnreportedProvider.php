<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\Branch;
use App\Models\InsuranceChangeReport;
use App\Models\InsuranceUnitSetting;
use App\Services\Hr\Inbox\HrInboxContext;
use Carbon\CarbonImmutable;

/**
 * Biến động tăng/giảm/điều chỉnh BHXH của một tháng chưa báo cơ quan BHXH và đã quá ngày hạn (payment_due_day của đơn vị) của tháng kế tiếp.
 * Chi nhánh chưa đặt ngày hạn thì không phát việc. Chỉ người có quyền xem bảo hiểm thấy. Mô tả không chứa số tiền. Số query cố định.
 */
class InsuranceChangeUnreportedProvider extends AbstractProvider
{
    protected string $type = 'insurance_change_unreported';

    protected string $label = 'Biến động BHXH chưa báo cơ quan';

    protected string $category = 'insurance';

    public function collect(HrInboxContext $ctx): iterable
    {
        if (! $ctx->user->can('view-insurance')) {
            return;
        }
        $groups = InsuranceChangeReport::query()->whereNull('reported_at')->whereNotNull('branch_id')
            ->when($ctx->branchIds !== null, fn ($q) => $q->whereIn('branch_id', $ctx->branchIds))
            ->selectRaw('branch_id, period_start, COUNT(*) as n')->groupBy('branch_id', 'period_start')->toBase()->get();
        if ($groups->isEmpty()) {
            return;
        }
        $branchIds = $groups->pluck('branch_id')->unique()->all();
        $dueDays = InsuranceUnitSetting::query()->whereIn('branch_id', $branchIds)->whereNotNull('payment_due_day')->pluck('payment_due_day', 'branch_id');
        $branches = Branch::query()->whereIn('id', $branchIds)->get(['id', 'name'])->keyBy('id');

        foreach ($groups as $group) {
            $dueDay = $dueDays->get($group->branch_id);
            if (! $dueDay) {
                continue;
            }
            $start = CarbonImmutable::parse($group->period_start)->startOfMonth();
            $next = $start->addMonthNoOverflow();
            $due = $next->day(min((int) $dueDay, $next->daysInMonth))->startOfDay();
            $late = (int) $due->diffInDays($ctx->today, false);
            if ($late <= 0) {
                continue;
            }
            $name = $branches->get($group->branch_id)?->name ?? 'Chi nhánh';

            yield $this->task("insurance_change:{$group->branch_id}:{$start->format('Y-m')}", 'action', "{$name}: còn {$group->n} biến động BHXH tháng {$start->format('m/Y')} chưa báo cơ quan",
                "Đã quá hạn {$due->format('d/m/Y')} {$late} ngày. Hãy báo tăng/giảm/điều chỉnh cho cơ quan BHXH rồi đánh dấu đã báo.", 'Biến động tháng '.$start->format('m/Y'), null, $due,
                ['insurance.index', ['branch' => $group->branch_id, 'month' => $start->format('Y-m'), 'tab' => 'changes'], 'Mở danh sách biến động', 'view-insurance'], null, null, (int) $group->branch_id, $name);
        }
    }
}
