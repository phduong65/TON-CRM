<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\Employee;
use App\Models\OnboardingTemplate;
use App\Services\Hr\Inbox\HrInboxContext;

class NewHireWithoutOnboardingProvider extends AbstractProvider
{
    protected string $type = 'new_hire_without_onboarding';

    protected string $label = 'Nhân viên mới chưa có hành trình hội nhập';

    protected string $category = 'onboarding';

    protected array $params = ['days' => 30];

    protected array $rules = [
        'days' => ['label' => 'Tính nhân viên vào làm trong (ngày)', 'rules' => 'integer|min:1|max:180'],
    ];

    public function collect(HrInboxContext $ctx): iterable
    {
        // Chưa có mẫu nào đang bật thì không có gì để bắt đầu
        if (! OnboardingTemplate::query()->where('is_active', true)->exists()) {
            return;
        }
        $days = (int) $ctx->param('days', 30);
        $employees = Employee::query()
            ->whereIn('id', $ctx->employeeIds)->where('is_active', true)
            ->where('joined_at', '>=', $ctx->today->subDays($days)->toDateString())
            ->whereDoesntHave('onboardings', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->with(self::PERSON_WITH)->orderBy('joined_at')->get();

        foreach ($employees as $employee) {
            $joined = $this->day($employee->joined_at);
            yield $this->task("onboarding_missing:{$employee->id}", 'action', "{$employee->name} chưa có hành trình hội nhập",
                'Nhân viên mới vào làm, chưa được gán mẫu hội nhập.', 'Vào làm '.$joined->format('d/m/Y'), $employee, $joined,
                ['onboarding.index', [], 'Bắt đầu hội nhập', 'start-onboarding']);
        }
    }
}
