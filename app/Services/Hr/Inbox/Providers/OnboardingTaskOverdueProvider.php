<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\OnboardingTask;
use App\Services\Hr\Inbox\HrInboxContext;

class OnboardingTaskOverdueProvider extends AbstractProvider
{
    protected string $type = 'onboarding_task_overdue';

    protected string $label = 'Việc hội nhập nhân sự mới quá hạn';

    protected string $category = 'onboarding';

    public function collect(HrInboxContext $ctx): iterable
    {
        $today = $ctx->today;
        $rows = OnboardingTask::query()
            ->with(['onboarding:id,employee_id,status', 'onboarding.employee:id,code,name,team_id,branch_id', 'onboarding.employee.team:id,name', 'onboarding.employee.branch:id,name'])
            ->select(['id', 'onboarding_id', 'title', 'due_date', 'is_required'])
            ->whereNull('done_at')->where('due_date', '<', $today->toDateString())
            ->whereHas('onboarding', fn ($q) => $q->where('status', 'active')->whereIn('employee_id', $ctx->employeeIds))
            ->orderBy('due_date')->orderBy('id')->get();

        foreach ($rows->groupBy('onboarding_id') as $onboardingId => $tasks) {
            $ids = $tasks->pluck('id')->sort()->values()->implode('-');
            // task_key tối đa 191 ký tự: danh sách dài thì rút gọn bằng băm (vẫn đổi khi tập việc quá hạn đổi).
            $suffix = strlen($ids) > 100 ? substr(md5($ids), 0, 16) : $ids;
            $employee = $tasks->first()->onboarding?->employee;
            $oldest = $this->day($tasks->first()->due_date);
            $requiredLate = $tasks->contains(fn ($t) => $t->is_required && $this->day($t->due_date)->diffInDays($today) > 7);
            $first = $tasks->first()->title;
            $more = $tasks->count() > 1 ? ' và '.($tasks->count() - 1).' việc khác' : '';
            yield $this->task("onboarding_overdue:{$onboardingId}:{$suffix}", $requiredLate ? 'urgent' : 'action',
                "{$tasks->count()} việc hội nhập đã quá hạn", "Việc cũ nhất: {$first}{$more}.", 'Việc trong hành trình hội nhập quá hạn hoàn thành',
                $employee, $oldest, ['onboarding.show', ['onboarding' => $onboardingId], 'Xem checklist', 'view-onboarding']);
        }
    }
}
