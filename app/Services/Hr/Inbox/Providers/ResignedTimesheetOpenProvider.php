<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\Employee;
use App\Models\TimesheetConfirmation;
use App\Services\Hr\Inbox\HrInboxContext;

class ResignedTimesheetOpenProvider extends AbstractProvider
{
    protected string $type = 'resigned_timesheet_open';

    protected string $label = 'Nhân viên nghỉ việc chưa chốt bảng công';

    protected string $category = 'attendance';

    protected array $params = ['lookback_months' => 2];

    protected array $rules = ['lookback_months' => ['label' => 'Xét nghỉ việc trong (tháng gần đây)', 'rules' => 'integer|min:0|max:24']];

    public function collect(HrInboxContext $ctx): iterable
    {
        $since = $ctx->today->startOfMonth()->subMonths((int) $ctx->param('lookback_months', 2));
        $employees = Employee::query()->with(self::PERSON_WITH)->whereIn('id', $ctx->employeeIds)
            ->whereNotNull('resigned_on')->where('resigned_on', '>=', $since->toDateString())->get();
        if ($employees->isEmpty()) {
            return [];
        }

        $confirmed = TimesheetConfirmation::query()->whereIn('employee_id', $employees->pluck('id'))->where('status', 'confirmed')
            ->get(['employee_id', 'month', 'year'])->mapWithKeys(fn ($c) => ["{$c->employee_id}|{$c->month}|{$c->year}" => true]);

        $tasks = [];
        foreach ($employees as $e) {
            $month = $e->resigned_on;
            if ($confirmed->has("{$e->id}|{$month->month}|{$month->year}")) {
                continue;
            }
            $tasks[] = $this->task("resigned_ts:{$e->id}:{$month->format('Y-m')}", 'action', 'Chưa chốt bảng công tháng nghỉ việc',
                "Nhân viên nghỉ việc ngày {$month->format('d/m/Y')} nhưng bảng công tháng {$month->format('m/Y')} chưa được xác nhận.",
                'Nghỉ việc '.$month->format('d/m/Y'), $e, $this->day($month),
                ['timesheet-confirmations.show', [$e->id], 'Mở bảng công', 'view-timesheet-confirmations']);
        }

        return $tasks;
    }
}
