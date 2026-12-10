<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\EmployeeContract;
use App\Services\Hr\Inbox\HrInboxContext;

class ResignedContractOpenProvider extends AbstractProvider
{
    protected string $type = 'resigned_contract_open';

    protected string $label = 'Đã nghỉ việc nhưng hợp đồng chưa chấm dứt';

    protected string $category = 'contract';

    protected bool $enabled = false;

    public function collect(HrInboxContext $ctx): iterable
    {
        $today = $ctx->today->toDateString();
        $contracts = EmployeeContract::query()->with(self::EMPLOYEE_WITH)
            ->whereIn('employee_id', \App\Models\Employee::query()->whereIn('id', $ctx->employeeIds)->where('is_active', false)->select('id'))
            ->whereNull('terminated_on')->where('starts_on', '<=', $today)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))->get();

        foreach ($contracts as $c) {
            yield $this->task("resigned_contract:{$c->id}", 'action', "Hợp đồng {$c->number} chưa chấm dứt",
                'Nhân viên đã nghỉ việc nhưng hợp đồng vẫn còn hiệu lực.', 'Nhân viên nghỉ việc, hợp đồng chưa chấm dứt', $c->employee, null,
                ['hr-contracts.index', [], 'Xem hợp đồng', 'view-employee-contracts']);
        }
    }
}
