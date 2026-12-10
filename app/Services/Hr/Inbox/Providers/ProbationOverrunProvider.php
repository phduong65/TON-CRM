<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Services\Hr\Inbox\HrInboxContext;
use App\Services\Hr\Inbox\HrTask;

class ProbationOverrunProvider extends AbstractProvider
{
    protected string $type = 'probation_overrun';

    protected string $label = 'Thử việc quá thời hạn';

    protected string $category = 'contract';

    // max_days chỉ là cấu hình; giới hạn pháp lý cần pháp chế xác nhận.
    protected array $params = ['max_days' => 60];

    protected array $rules = ['max_days' => ['label' => 'Thử việc tối đa (ngày) — cần pháp chế xác nhận', 'rules' => 'integer|min:1|max:365']];

    public function collect(HrInboxContext $ctx): iterable
    {
        $max = (int) $ctx->param('max_days', 60);
        $today = $ctx->today->toDateString();
        $tasks = [];

        // (a) Hợp đồng thử việc dài hơn mức tối đa
        $probation = EmployeeContract::query()->with(self::EMPLOYEE_WITH)
            ->whereIn('employee_id', $this->activeIds($ctx))
            ->where('type', 'probation')->whereNull('terminated_on')->whereNotNull('ends_on')->get();
        foreach ($probation as $c) {
            $length = (int) $c->starts_on->diffInDays($c->ends_on);
            if ($length > $max) {
                $tasks["probation:{$c->employee_id}:{$c->id}"] = $this->task("probation:{$c->employee_id}:{$c->id}", 'action',
                    "Thử việc dài {$length} ngày", "Hợp đồng thử việc {$c->number} vượt mức cấu hình {$max} ngày.",
                    "Thử việc {$length} ngày > {$max} ngày (cần pháp chế xác nhận)", $c->employee, $this->day($c->ends_on),
                    ['hr-contracts.index', [], 'Xem hợp đồng', 'view-employee-contracts']);
            }
        }

        // (b) NV đang thử việc nhưng thời hạn đã hết, chưa có hợp đồng chính thức
        $employees = Employee::query()->with(self::PERSON_WITH)->whereIn('id', $ctx->employeeIds)
            ->where('is_active', true)->where('employment_type', 'probation')->get();
        if ($employees->isNotEmpty()) {
            $ids = $employees->pluck('id')->all();
            $latestProbation = EmployeeContract::query()->whereIn('employee_id', $ids)->where('type', 'probation')->whereNull('terminated_on')
                ->orderBy('starts_on')->get(['id', 'employee_id', 'ends_on'])->keyBy('employee_id');
            $official = EmployeeContract::query()->whereIn('employee_id', $ids)->where('type', '!=', 'probation')->whereNull('terminated_on')
                ->where('starts_on', '<=', $today)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))
                ->pluck('employee_id')->flip();

            foreach ($employees as $e) {
                if ($official->has($e->id)) {
                    continue;
                }
                $c = $latestProbation->get($e->id);
                if ($c) {
                    $over = $c->ends_on && $c->ends_on->lt($ctx->today);
                    $suffix = (string) $c->id;
                    $due = $this->day($c->ends_on);
                } else {
                    $over = $e->joined_at && $e->joined_at->copy()->addDays($max)->lt($ctx->today);
                    $suffix = 'joined';
                    $due = $e->joined_at ? $this->day($e->joined_at)->addDays($max) : null;
                }
                if ($over) {
                    $tasks["probation:{$e->id}:{$suffix}"] = $this->task("probation:{$e->id}:{$suffix}", 'urgent',
                        'Hết thời gian thử việc', 'Nhân viên vẫn ở trạng thái thử việc nhưng chưa có hợp đồng chính thức.',
                        'Thử việc đã hết/vượt '.$max.' ngày, chưa có HĐ chính thức (cần pháp chế xác nhận)', $e, $due,
                        ['hr-contracts.index', [], 'Xem hợp đồng', 'view-employee-contracts']);
                }
            }
        }

        return array_values($tasks);
    }
}
