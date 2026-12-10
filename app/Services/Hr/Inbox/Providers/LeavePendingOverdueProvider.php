<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\LeaveRequest;
use App\Services\Hr\Inbox\HrInboxContext;

class LeavePendingOverdueProvider extends AbstractProvider
{
    protected string $type = 'leave_pending_overdue';

    protected string $label = 'Đơn nghỉ phép chưa duyệt đã quá ngày nghỉ';

    protected string $category = 'leave';

    public function collect(HrInboxContext $ctx): iterable
    {
        $requests = LeaveRequest::query()->with(self::EMPLOYEE_WITH)
            ->whereIn('employee_id', $this->activeIds($ctx))
            ->where('status', 'pending')->where('date_from', '<', $ctx->today->toDateString())->get();

        foreach ($requests as $r) {
            $due = $this->day($r->date_from);
            yield $this->task("leave_pending:{$r->id}", 'urgent', "Đơn {$r->code} chưa được duyệt",
                'Ngày nghỉ đã bắt đầu nhưng đơn vẫn chờ duyệt.', 'Bắt đầu nghỉ '.$due->format('d/m/Y').', trạng thái chờ duyệt',
                $r->employee, $due, ['leave-requests.index', [], 'Mở đơn nghỉ', 'approve-leave-requests']);
        }
    }
}
