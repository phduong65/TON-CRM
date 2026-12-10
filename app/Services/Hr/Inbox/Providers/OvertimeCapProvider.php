<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Services\Hr\Inbox\HrInboxContext;

class OvertimeCapProvider extends AbstractProvider
{
    protected string $type = 'overtime_cap';

    protected string $label = 'Tăng ca vượt mức trong tháng';

    protected string $category = 'attendance';

    protected bool $enabled = false;

    protected array $params = ['max_hours' => 40];

    protected array $rules = ['max_hours' => ['label' => 'Tăng ca tối đa/tháng (giờ) — cần pháp chế xác nhận', 'rules' => 'numeric|min:1|max:300']];

    public function collect(HrInboxContext $ctx): iterable
    {
        $max = (float) $ctx->param('max_hours', 40);
        $totals = AttendanceLog::query()->whereIn('employee_id', $this->activeIds($ctx))
            ->whereBetween('work_date', [$ctx->today->startOfMonth()->toDateString(), $ctx->today->toDateString()])
            ->selectRaw('employee_id, sum(overtime_hours) as ot')->groupBy('employee_id')->pluck('ot', 'employee_id')
            ->filter(fn ($hours) => (float) $hours > $max);
        if ($totals->isEmpty()) {
            return [];
        }

        $tasks = [];
        foreach (Employee::query()->with(self::PERSON_WITH)->whereIn('id', $totals->keys())->get() as $e) {
            $tasks[] = $this->task("overtime_cap:{$e->id}:{$ctx->today->format('Y-m')}", 'action', 'Tăng ca vượt mức',
                'Đã tăng ca '.round((float) $totals[$e->id], 1)." giờ trong tháng (mức {$max}).", 'Tổng giờ tăng ca > '.$max, $e, null,
                ['attendance-logs.index', ['employee_id' => $e->id], 'Xem chấm công', 'view-attendance']);
        }

        return $tasks;
    }
}
