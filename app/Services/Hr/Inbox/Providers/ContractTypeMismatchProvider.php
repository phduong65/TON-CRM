<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\EmployeeContract;
use App\Services\Hr\Inbox\HrInboxContext;

class ContractTypeMismatchProvider extends AbstractProvider
{
    protected string $type = 'contract_type_mismatch';

    protected string $label = 'Loại hợp đồng không khớp loại nhân sự';

    protected string $category = 'contract';

    protected bool $enabled = false;

    private const PART = [...EmployeeContract::PART_TIME_TYPES, 'collaborator'];

    public function collect(HrInboxContext $ctx): iterable
    {
        $today = $ctx->today->toDateString();
        $contracts = EmployeeContract::query()->with(['employee:id,code,name,team_id,branch_id,employment_type', 'employee.team:id,name', 'employee.branch:id,name'])
            ->whereIn('employee_id', $this->activeIds($ctx))->whereNull('terminated_on')->where('starts_on', '<=', $today)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))->get();

        foreach ($contracts as $c) {
            $employment = $c->employee?->employment_type;
            $isPartContract = in_array($c->type, self::PART, true);
            $mismatch = ($employment === 'full_time' && $isPartContract) || ($employment === 'part_time' && ! $isPartContract && $c->type !== 'probation');
            if ($mismatch) {
                yield $this->task("contract_mismatch:{$c->employee_id}:{$c->id}", 'action', 'Loại hợp đồng không khớp',
                    "Nhân viên {$employment} đang có {$c->typeLabel()}.", 'Loại nhân sự và loại hợp đồng không tương ứng', $c->employee, null,
                    ['hr-contracts.index', [], 'Xem hợp đồng', 'view-employee-contracts']);
            }
        }
    }
}
