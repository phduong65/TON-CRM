<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\Employee;
use App\Models\ShiftSchedule;
use App\Models\Team;
use App\Services\Hr\Inbox\HrInboxContext;

class ScheduleMissingProvider extends AbstractProvider
{
    protected string $type = 'schedule_missing';

    protected string $label = 'Chưa xếp ca tuần sau';

    protected string $category = 'attendance';

    protected array $params = ['days_before' => 3];

    protected array $rules = ['days_before' => ['label' => 'Nhắc trước thứ Hai (ngày)', 'rules' => 'integer|min:1|max:14']];

    public function collect(HrInboxContext $ctx): iterable
    {
        $monday = $ctx->today->next(1)->startOfDay();
        if ($ctx->today->diffInDays($monday) > (int) $ctx->param('days_before', 3)) {
            return [];
        }
        $sunday = $monday->addDays(6);

        $employees = Employee::query()->whereIn('id', $ctx->employeeIds)->where('is_active', true)->whereNotNull('team_id')
            ->whereHas('team', fn ($q) => $q->where('is_office', false))->get(['id', 'team_id']);
        if ($employees->isEmpty()) {
            return [];
        }
        $scheduled = ShiftSchedule::query()->whereIn('employee_id', $employees->pluck('id'))->where('status', 'scheduled')
            ->whereBetween('work_date', [$monday->toDateString(), $sunday->toDateString()])->distinct()->pluck('employee_id')->flip();

        $missingByTeam = $employees->reject(fn ($e) => $scheduled->has($e->id))->groupBy('team_id')->map->count();
        if ($missingByTeam->isEmpty()) {
            return [];
        }

        $tasks = [];
        foreach (Team::query()->with('branch:id,name')->whereIn('id', $missingByTeam->keys())->get() as $t) {
            $n = $missingByTeam[$t->id];
            $tasks[] = $this->task("schedule_missing:{$t->id}:{$monday->toDateString()}", 'action', "{$t->name}: chưa xếp ca tuần sau",
                "{$n} nhân viên chưa có ca từ {$monday->format('d/m')} đến {$sunday->format('d/m')}.",
                'Tuần bắt đầu '.$monday->format('d/m/Y'), null, $monday,
                ['shift-schedules.index', [], 'Mở xếp ca', 'view-shift-schedules'], $t->id, $t->name, $t->branch_id, $t->branch?->name);
        }

        return $tasks;
    }
}
