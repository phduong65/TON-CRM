<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\AssetAssignment;
use App\Models\Employee;
use App\Services\Hr\Inbox\HrInboxContext;

class ResignedHoldingAssetsProvider extends AbstractProvider
{
    protected string $type = 'resigned_holding_assets';

    protected string $label = 'Đã nghỉ việc nhưng còn giữ tài sản';

    protected string $category = 'asset';

    public function collect(HrInboxContext $ctx): iterable
    {
        $resigned = Employee::query()->whereIn('id', $ctx->employeeIds)->where('is_active', false)->select('id');
        $open = AssetAssignment::query()
            ->with(['employee:id,code,name,team_id,branch_id,resigned_on', 'employee.team:id,name', 'employee.branch:id,name', 'asset:id,code,name'])
            ->whereNull('returned_on')->whereIn('employee_id', $resigned)->orderBy('id')->get();

        foreach ($open->groupBy('employee_id') as $employeeId => $rows) {
            $ids = $rows->pluck('id')->sort()->values()->implode('-');
            // task_key tối đa 191 ký tự: danh sách dài thì rút gọn bằng băm (vẫn đổi khi tập lượt giao đổi).
            $suffix = strlen($ids) > 100 ? substr(md5($ids), 0, 16) : $ids;
            $employee = $rows->first()->employee;
            $codes = $rows->map(fn ($r) => $r->asset?->code)->filter()->implode(', ');
            yield $this->task("asset_return:{$employeeId}:{$suffix}", 'urgent', "Đã nghỉ việc nhưng còn giữ {$rows->count()} tài sản",
                "Cần thu hồi: {$codes}.", 'Nhân viên nghỉ việc, tài sản chưa thu hồi', $employee, $this->day($employee?->resigned_on),
                ['assets.index', ['tab' => 'holders', 'employee_id' => $employeeId], 'Lập phiếu thu hồi', 'assign-assets']);
        }
    }
}
