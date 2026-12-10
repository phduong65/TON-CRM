<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Services\Hr\Inbox\HrInboxContext;

class NextContractMustBeIndefiniteProvider extends AbstractProvider
{
    protected string $type = 'next_contract_must_be_indefinite';

    protected string $label = 'Đã có 2 HĐ xác định thời hạn — HĐ kế tiếp cần không thời hạn';

    protected string $category = 'contract';

    protected bool $enabled = false;

    // Quy tắc pháp lý: cần pháp chế xác nhận trước khi bật.
    public function collect(HrInboxContext $ctx): iterable
    {
        $fixed = EmployeeContract::query()->whereIn('employee_id', $this->activeIds($ctx))->whereNull('terminated_on')
            ->whereIn('type', ['fixed_12', 'fixed_24', 'fixed_36'])->get(['employee_id'])->groupBy('employee_id')->filter(fn ($g) => $g->count() >= 2)->keys();
        if ($fixed->isEmpty()) {
            return [];
        }
        $indefinite = EmployeeContract::query()->whereIn('employee_id', $fixed)->whereNull('terminated_on')->where('type', 'indefinite')->pluck('employee_id')->flip();

        $tasks = [];
        foreach (Employee::query()->with(self::PERSON_WITH)->whereIn('id', $fixed)->get() as $e) {
            if ($indefinite->has($e->id)) {
                continue;
            }
            $tasks[] = $this->task("next_indefinite:{$e->id}", 'action', 'Hợp đồng kế tiếp cần không xác định thời hạn',
                'Nhân viên đã có từ 2 hợp đồng xác định thời hạn liên tiếp (cần pháp chế xác nhận quy tắc).', '≥ 2 hợp đồng xác định thời hạn, chưa có HĐ không thời hạn', $e, null,
                ['hr-contracts.index', [], 'Xem hợp đồng', 'view-employee-contracts']);
        }

        return $tasks;
    }
}
