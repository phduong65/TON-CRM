<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\InsuranceC12Record;
use App\Services\Hr\Inbox\HrInboxContext;

/**
 * Số liệu mẫu C12 lệch so với danh sách đóng BHXH của hệ thống (đối soát ở C12ReconciliationService).
 * Chỉ người có quyền xem bảo hiểm thấy. Mô tả không chứa số tiền. Số query cố định.
 */
class InsuranceC12MismatchProvider extends AbstractProvider
{
    protected string $type = 'insurance_c12_mismatch';

    protected string $label = 'Mẫu C12 lệch số liệu hệ thống';

    protected string $category = 'insurance';

    public function collect(HrInboxContext $ctx): iterable
    {
        if (! $ctx->user->can('view-insurance')) {
            return;
        }
        $records = InsuranceC12Record::query()->with('branch:id,name')->where('match_status', 'mismatched')
            ->when($ctx->branchIds !== null, fn ($q) => $q->whereIn('branch_id', $ctx->branchIds))
            ->get(['id', 'branch_id', 'period_start', 'match_status', 'mismatches']);

        foreach ($records as $record) {
            $month = $record->period_start->format('m/Y');
            $name = $record->branch?->name ?? 'Chi nhánh';
            $labels = collect($record->mismatches ?? [])->pluck('label')->filter()->implode(', ');
            $hash = substr(md5(json_encode($record->mismatches ?? [])), 0, 8);

            yield $this->task("insurance_c12:{$record->id}:{$hash}", 'urgent', "{$name}: mẫu C12 tháng {$month} lệch số liệu hệ thống",
                'Các mục lệch: '.($labels !== '' ? $labels : 'xem chi tiết').'.', 'C12 tháng '.$month, null, null,
                ['insurance.c12.index', ['branch' => $record->branch_id, 'month' => $record->period_start->format('Y-m')], 'Xem C12', 'view-insurance'], null, null, (int) $record->branch_id, $name);
        }
    }
}
