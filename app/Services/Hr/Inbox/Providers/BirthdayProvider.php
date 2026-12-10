<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\EmployeeProfile;
use App\Services\Hr\Inbox\HrInboxContext;

class BirthdayProvider extends AbstractProvider
{
    protected string $type = 'birthday';

    protected string $label = 'Sinh nhật trong tháng';

    protected string $category = 'profile';

    public function collect(HrInboxContext $ctx): iterable
    {
        $profiles = EmployeeProfile::query()->with(self::EMPLOYEE_WITH)
            ->whereIn('employee_id', $this->activeIds($ctx))
            ->whereNotNull('date_of_birth')->whereMonth('date_of_birth', $ctx->today->month)->get();

        foreach ($profiles as $p) {
            $dob = $this->day($p->date_of_birth);
            $due = $ctx->today->startOfMonth()->setDay(min($dob->day, $ctx->today->daysInMonth));
            yield $this->task("birthday:{$p->employee_id}:{$ctx->today->year}", 'watch', 'Sinh nhật nhân viên',
                'Sinh nhật ngày '.$due->format('d/m').'.', 'Ngày sinh '.$dob->format('d/m'), $p->employee, $due,
                ['hr-profiles.show', [$p->employee_id], 'Xem hồ sơ', 'view-hr-profiles']);
        }
    }
}
