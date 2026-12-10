<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Services\Hr\Inbox\HrInboxContext;

class LateRepeatedProvider extends AbstractProvider
{
    protected string $type = 'late_repeated';

    protected string $label = 'Đi muộn nhiều lần trong tháng';

    protected string $category = 'attendance';

    protected array $params = ['count' => 3, 'min_minutes' => 1];

    protected array $rules = [
        'count' => ['label' => 'Số lần đi muộn', 'rules' => 'integer|min:1|max:31'],
        'min_minutes' => ['label' => 'Muộn tối thiểu (phút)', 'rules' => 'integer|min:1|max:600'],
    ];

    public function collect(HrInboxContext $ctx): iterable
    {
        $counts = AttendanceLog::query()->whereIn('employee_id', $this->activeIds($ctx))
            ->whereBetween('work_date', [$ctx->today->startOfMonth()->toDateString(), $ctx->today->toDateString()])
            ->where('late_minutes', '>=', (int) $ctx->param('min_minutes', 1))
            ->selectRaw('employee_id, count(*) as late_count')->groupBy('employee_id')
            ->havingRaw('count(*) >= ?', [(int) $ctx->param('count', 3)])->pluck('late_count', 'employee_id');
        if ($counts->isEmpty()) {
            return [];
        }

        $tasks = [];
        foreach (Employee::query()->with(self::PERSON_WITH)->whereIn('id', $counts->keys())->get() as $e) {
            $n = (int) $counts[$e->id];
            $tasks[] = $this->task("late:{$e->id}:{$ctx->today->format('Y-m')}", 'action', "Đi muộn {$n} lần trong tháng",
                "Đã đi muộn {$n} lần từ đầu tháng.", "{$n} lần muộn từ ".$ctx->today->startOfMonth()->format('d/m'), $e, null,
                ['attendance-logs.index', ['employee_id' => $e->id], 'Xem chấm công', 'view-attendance']);
        }

        return $tasks;
    }
}
