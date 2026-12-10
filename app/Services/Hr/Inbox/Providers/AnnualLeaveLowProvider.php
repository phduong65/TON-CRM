<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\Employee;
use App\Services\AnnualLeaveService;
use App\Services\Hr\Inbox\HrInboxContext;

class AnnualLeaveLowProvider extends AbstractProvider
{
    protected string $type = 'annual_leave_low';

    protected string $label = 'Phép năm sắp hết';

    protected string $category = 'leave';

    protected array $params = ['remaining' => 2];

    protected array $rules = ['remaining' => ['label' => 'Cảnh báo khi còn ≤ (ngày)', 'rules' => 'numeric|min:0|max:12']];

    public function collect(HrInboxContext $ctx): iterable
    {
        $service = app(AnnualLeaveService::class);
        $year = $ctx->today->year;
        $threshold = (float) $ctx->param('remaining', 2);

        $employees = Employee::query()->with(self::PERSON_WITH)->whereIn('id', $ctx->employeeIds)
            ->where('is_active', true)->where('employment_type', 'full_time')->where('is_office', true)->get();
        if ($employees->isEmpty()) {
            return [];
        }
        $used = $service->usedDaysMap($employees->pluck('id')->all(), $year);

        $tasks = [];
        foreach ($employees as $e) {
            $entitled = $service->entitledDays($e, $year);
            if ($entitled <= 0) {
                continue;
            }
            $remaining = round($entitled - ($used[$e->id] ?? 0), 2);
            if ($remaining > $threshold) {
                continue;
            }
            $exhausted = $remaining <= 0;
            $tasks[] = $this->task("annual_leave:{$e->id}:{$year}:".($exhausted ? 'exhausted' : 'low'), $exhausted ? 'action' : 'watch',
                $exhausted ? 'Đã hết phép năm' : 'Phép năm sắp hết',
                $exhausted ? 'Nhân viên đã dùng hết phép năm.' : "Còn {$remaining} ngày phép năm {$year}.",
                "Được hưởng {$entitled}, đã dùng ".($used[$e->id] ?? 0).' ngày', $e, null,
                ['hr-profiles.show', [$e->id], 'Xem hồ sơ', 'view-hr-profiles']);
        }

        return $tasks;
    }
}
