<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\Employee;
use App\Services\Hr\Inbox\HrInboxContext;

/** Nhân viên đã nghỉ việc nhưng tài khoản đăng nhập vẫn đang mở — cần khóa. */
class ResignedAccountOpenProvider extends AbstractProvider
{
    protected string $type = 'resigned_account_open';

    protected string $label = 'Đã nghỉ việc nhưng tài khoản vẫn đang mở';

    protected string $category = 'account';

    public function collect(HrInboxContext $ctx): iterable
    {
        $employees = Employee::query()
            ->whereIn('id', $ctx->employeeIds)->where('is_active', false)->whereNotNull('user_id')
            ->whereHas('user', fn ($q) => $q->where('status', 'active'))
            ->with(['team:id,name', 'branch:id,name'])->orderBy('resigned_on')->orderBy('id')->get();

        foreach ($employees as $employee) {
            $resigned = $this->day($employee->resigned_on);
            yield $this->task("account_open:{$employee->id}:{$employee->user_id}", 'urgent', "{$employee->name} đã nghỉ việc nhưng tài khoản vẫn mở",
                'Cần khóa tài khoản để chặn đăng nhập trái phép.', 'Nhân viên nghỉ việc, tài khoản đăng nhập chưa khóa', $employee, $resigned,
                ['staff-accounts.index', ['status' => 'resigned_open'], 'Khóa tài khoản', 'provision-staff-accounts']);
        }
    }
}
