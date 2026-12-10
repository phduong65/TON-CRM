<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\EmployeeContract;
use App\Services\Hr\Inbox\HrInboxContext;

class ContractExpiringProvider extends AbstractProvider
{
    protected string $type = 'contract_expiring';

    protected string $label = 'Hợp đồng sắp hết hạn';

    protected string $category = 'contract';

    protected array $params = ['days' => 30, 'urgent_days' => 7];

    protected array $rules = [
        'days' => ['label' => 'Báo trước (ngày)', 'rules' => 'integer|min:1|max:365'],
        'urgent_days' => ['label' => 'Mức gấp khi còn ≤ (ngày)', 'rules' => 'integer|min:0|max:365'],
    ];

    public function collect(HrInboxContext $ctx): iterable
    {
        $today = $ctx->today->toDateString();
        $days = (int) $ctx->param('days', 30);
        $urgent = (int) $ctx->param('urgent_days', 7);

        $contracts = EmployeeContract::query()->with(self::EMPLOYEE_WITH)
            ->whereIn('employee_id', $this->activeIds($ctx))
            ->whereNull('terminated_on')->whereNotNull('ends_on')
            ->where('starts_on', '<=', $today)
            ->whereBetween('ends_on', [$today, $ctx->today->addDays($days)->toDateString()])
            ->whereNotExists(function ($q) {
                $q->from('employee_contracts as c2')->whereColumn('c2.employee_id', 'employee_contracts.employee_id')
                    ->whereColumn('c2.id', '!=', 'employee_contracts.id')->whereNull('c2.deleted_at')->whereNull('c2.terminated_on')
                    ->whereColumn('c2.starts_on', '>', 'employee_contracts.starts_on');
            })->get();

        foreach ($contracts as $c) {
            $due = $this->day($c->ends_on);
            $left = (int) $ctx->today->diffInDays($due);
            yield $this->task("contract_expiring:{$c->id}:{$due->toDateString()}", $left <= $urgent ? 'urgent' : 'action',
                "Hợp đồng {$c->number} sắp hết hạn", "Còn {$left} ngày. Cần gia hạn hoặc chấm dứt hợp đồng.",
                'Hết hạn '.$due->format('d/m/Y').', chưa có hợp đồng mới', $c->employee, $due,
                ['hr-contracts.index', [], 'Xem hợp đồng', 'view-employee-contracts']);
        }
    }
}
