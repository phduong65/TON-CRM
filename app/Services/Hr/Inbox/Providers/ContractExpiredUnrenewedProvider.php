<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\EmployeeContract;
use App\Services\Hr\Inbox\HrInboxContext;

class ContractExpiredUnrenewedProvider extends AbstractProvider
{
    protected string $type = 'contract_expired_unrenewed';

    protected string $label = 'Hợp đồng đã hết hạn chưa gia hạn';

    protected string $category = 'contract';

    protected array $params = ['lookback_days' => 365];

    protected array $rules = ['lookback_days' => ['label' => 'Xét trong (ngày gần đây)', 'rules' => 'integer|min:1|max:3650']];

    public function collect(HrInboxContext $ctx): iterable
    {
        $today = $ctx->today->toDateString();

        $contracts = EmployeeContract::query()->with(self::EMPLOYEE_WITH)
            ->whereIn('employee_id', $this->activeIds($ctx))
            ->whereNull('terminated_on')->whereNotNull('ends_on')
            ->where('ends_on', '<', $today)
            ->where('ends_on', '>=', $ctx->today->subDays((int) $ctx->param('lookback_days', 365))->toDateString())
            ->whereNotExists(function ($q) use ($today) {
                $q->from('employee_contracts as c2')->whereColumn('c2.employee_id', 'employee_contracts.employee_id')
                    ->whereColumn('c2.id', '!=', 'employee_contracts.id')->whereNull('c2.deleted_at')->whereNull('c2.terminated_on')
                    ->where(function ($w) use ($today) {
                        $w->where(function ($e) use ($today) {
                            $e->where('c2.starts_on', '<=', $today)->where(fn ($x) => $x->whereNull('c2.ends_on')->orWhere('c2.ends_on', '>=', $today));
                        })->orWhereColumn('c2.starts_on', '>', 'employee_contracts.ends_on');
                    });
            })->get();

        foreach ($contracts as $c) {
            $due = $this->day($c->ends_on);
            $ago = (int) $due->diffInDays($ctx->today);
            yield $this->task("contract_expired:{$c->id}", 'urgent', "Hợp đồng {$c->number} đã hết hạn",
                "Đã hết hạn {$ago} ngày nhưng nhân viên vẫn đang làm việc và chưa có hợp đồng hiệu lực.",
                'Hết hạn '.$due->format('d/m/Y').', không có hợp đồng hiệu lực', $c->employee, $due,
                ['hr-contracts.index', [], 'Xem hợp đồng', 'view-employee-contracts']);
        }
    }
}
