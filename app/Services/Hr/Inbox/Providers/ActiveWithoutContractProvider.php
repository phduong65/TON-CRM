<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\Employee;
use App\Services\Hr\Inbox\HrInboxContext;

class ActiveWithoutContractProvider extends AbstractProvider
{
    protected string $type = 'active_without_contract';

    protected string $label = 'Đang làm việc nhưng chưa có hợp đồng hiệu lực';

    protected string $category = 'contract';

    protected bool $enabled = false;

    public function collect(HrInboxContext $ctx): iterable
    {
        $today = $ctx->today->toDateString();
        $employees = Employee::query()->with(self::PERSON_WITH)->whereIn('id', $ctx->employeeIds)->where('is_active', true)
            ->whereNotExists(function ($q) use ($today) {
                $q->from('employee_contracts as c')->whereColumn('c.employee_id', 'employees.id')->whereNull('c.deleted_at')->whereNull('c.terminated_on')
                    ->where('c.starts_on', '<=', $today)->where(fn ($x) => $x->whereNull('c.ends_on')->orWhere('c.ends_on', '>=', $today));
            })->get();

        foreach ($employees as $e) {
            yield $this->task("no_contract:{$e->id}", 'action', 'Chưa có hợp đồng hiệu lực', 'Nhân viên đang làm việc nhưng không có hợp đồng nào còn hiệu lực.',
                'Không có hợp đồng hiệu lực hôm nay', $e, null, ['hr-contracts.index', [], 'Xem hợp đồng', 'view-employee-contracts']);
        }
    }
}
