<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\Branch;
use App\Models\HrRecurringTask;
use App\Models\HrTaskResolution;
use App\Services\Hr\Inbox\HrInboxContext;

class RecurringProvider extends AbstractProvider
{
    protected string $type = 'recurring';

    protected string $label = 'Việc định kỳ hàng tháng';

    protected string $category = 'recurring';

    public function collect(HrInboxContext $ctx): iterable
    {
        $query = HrRecurringTask::query()->with('owner:id,name')->where('is_active', true)->orderBy('sort_order')->orderBy('id');
        if ($ctx->branchIds !== null) {
            $query->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $ctx->branchIds));
        }
        $tasks = $query->get();
        if ($tasks->isEmpty()) {
            return [];
        }
        $routes = config('hr-inbox.recurring_routes', []);
        $branches = Branch::whereIn('id', $tasks->pluck('branch_id')->filter())->pluck('name', 'id');

        $keys = [];
        foreach ($tasks as $t) {
            for ($m = 0; $m < 3; $m++) {
                $keys[] = $t->periodKey($ctx->today->startOfMonth()->addMonthsNoOverflow($m));
            }
        }
        $resolved = HrTaskResolution::whereIn('task_key', $keys)->pluck('task_key')->all();
        $includeUpcoming = (bool) $ctx->param('include_upcoming', false);

        $result = [];
        foreach ($tasks as $t) {
            $next = $t->nextOccurrence($ctx->today, $resolved);
            $due = $next['due'];
            if (! $includeUpcoming && $ctx->today->lt($due->subDays($t->remind_before_days))) {
                continue;
            }
            $overdue = $ctx->today->gt($due);
            $route = $t->target_route && isset($routes[$t->target_route]) ? $routes[$t->target_route] : null;
            $note = $t->shiftNote($next['month']);
            $result[] = $this->task($next['key'], $overdue ? 'urgent' : 'action', $t->name,
                'Việc định kỳ hàng tháng'.($t->owner ? ' · phụ trách: '.$t->owner->name : '').'.',
                "Hạn ngày {$due->format('d/m/Y')} (ngày {$t->day_of_month} hàng tháng)".($note ? ', '.$note : ''), null, $due,
                $route ? [$t->target_route, [], $route['label'], $route['permission']] : null,
                null, null, $t->branch_id, $t->branch_id ? ($branches[$t->branch_id] ?? null) : null);
        }

        return $result;
    }
}
