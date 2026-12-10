<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\InsuranceC12Record;
use App\Services\Hr\Inbox\HrInboxContext;

/**
 * Mẫu C12 cho thấy còn nợ BHXH (số dư kỳ trước âm) hoặc có tiền chậm đóng.
 * Chỉ người có quyền xem bảo hiểm thấy. Mô tả không chứa số tiền. Số query cố định.
 */
class InsuranceDebtProvider extends AbstractProvider
{
    protected string $type = 'insurance_debt';

    protected string $label = 'Còn nợ hoặc chậm đóng BHXH theo C12';

    protected string $category = 'insurance';

    public function collect(HrInboxContext $ctx): iterable
    {
        if (! $ctx->user->can('view-insurance')) {
            return;
        }
        $records = InsuranceC12Record::query()->with('branch:id,name')
            ->where(fn ($q) => $q->where('prior_balance', '<', 0)->orWhere('late_interest', '>', 0))
            // Chỉ xét bản C12 MỚI NHẤT của mỗi chi nhánh: nợ cũ đã được các tháng sau phản ánh.
            ->whereNotExists(fn ($q) => $q->from('insurance_c12_records as newer')->whereColumn('newer.branch_id', 'insurance_c12_records.branch_id')
                ->whereColumn('newer.period_start', '>', 'insurance_c12_records.period_start'))
            ->when($ctx->branchIds !== null, fn ($q) => $q->whereIn('branch_id', $ctx->branchIds))
            ->get(['id', 'branch_id', 'period_start', 'prior_balance', 'late_interest']);

        foreach ($records as $record) {
            $month = $record->period_start->format('m/Y');
            $name = $record->branch?->name ?? 'Chi nhánh';
            $reasons = array_filter([(float) $record->prior_balance < 0 ? 'số dư kỳ trước âm (nợ)' : null, (float) $record->late_interest > 0 ? 'có tiền chậm đóng' : null]);

            yield $this->task("insurance_debt:{$record->id}", 'urgent', "{$name}: C12 tháng {$month} cho thấy còn nợ hoặc chậm đóng BHXH",
                'Theo mẫu C12: '.implode(', ', $reasons).'. Cần kiểm tra và nộp bổ sung.', 'C12 tháng '.$month, null, null,
                ['insurance.c12.index', ['branch' => $record->branch_id, 'month' => $record->period_start->format('Y-m')], 'Xem C12', 'view-insurance'], null, null, (int) $record->branch_id, $name);
        }
    }
}
