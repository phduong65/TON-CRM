<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\EmployeeContract;
use App\Models\PayrollStaffingLine;
use App\Models\PayrollStaffingSheet;
use App\Services\Hr\Inbox\HrInboxContext;
use App\Services\Hr\Payroll\PayrollParameterResolver;

/**
 * Nhân viên bán thời gian có lương từ mức tối thiểu phải đóng bảo hiểm (tham số insurance.part_time_min_salary, tra qua Resolver)
 * nhưng cơ cấu nhân sự tháng hiện tại đang để "không đóng bảo hiểm". Thiếu tham số thì không phát việc.
 * Chỉ người có quyền xem bảo hiểm thấy. Mô tả không chứa số tiền. Số query cố định.
 */
class PartTimeInsuranceRequiredProvider extends AbstractProvider
{
    protected string $type = 'part_time_insurance_required';

    protected string $label = 'Nhân viên bán thời gian đủ mức lương nhưng chưa đóng bảo hiểm';

    protected string $category = 'insurance';

    public function collect(HrInboxContext $ctx): iterable
    {
        if (! $ctx->user->can('view-insurance')) {
            return;
        }
        $month = $ctx->today->startOfMonth();
        $sheets = PayrollStaffingSheet::query()->where('period_start', $month->toDateString())
            ->when($ctx->branchIds !== null, fn ($q) => $q->whereIn('branch_id', $ctx->branchIds))->get(['id', 'branch_id']);
        if ($sheets->isEmpty()) {
            return;
        }
        $branchIds = $sheets->pluck('branch_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $params = app(PayrollParameterResolver::class)->resolveManyForBranches(['insurance.part_time_min_salary'], $branchIds, $month->toDateString());
        $thresholds = [];
        foreach ($sheets as $sheet) {
            $value = isset($params[(int) $sheet->branch_id]['insurance.part_time_min_salary']) ? $params[(int) $sheet->branch_id]['insurance.part_time_min_salary']->value : null;
            // Ngưỡng 0 (hoặc âm) coi như chưa đặt: không phát việc cho mọi nhân viên bán thời gian.
            if (is_numeric($value) && (int) $value > 0) {
                $thresholds[(int) $sheet->id] = (int) $value;
            }
        }
        if ($thresholds === []) {
            return;
        }
        $branchOf = $sheets->pluck('branch_id', 'id');
        $lines = PayrollStaffingLine::query()->with(self::EMPLOYEE_WITH)->whereIn('sheet_id', array_keys($thresholds))->where('is_insured', false)
            ->where(fn ($q) => $q->where('employment_type', 'part_time')->orWhereIn('contract_type', EmployeeContract::PART_TIME_TYPES))
            ->get(['id', 'sheet_id', 'employee_id', 'base_salary']);

        foreach ($lines as $line) {
            if (! $line->employee || (int) round((float) $line->base_salary) < $thresholds[(int) $line->sheet_id]) {
                continue;
            }
            $employee = $line->employee;
            yield $this->task("part_time_insurance:{$employee->id}:{$month->format('Y-m')}", 'urgent', "{$employee->name}: bán thời gian đủ mức lương phải đóng bảo hiểm",
                "Cơ cấu nhân sự tháng {$month->format('m/Y')} đang để không đóng bảo hiểm. Hãy kiểm tra điều kiện đóng bảo hiểm.", 'Cơ cấu tháng '.$month->format('m/Y'), $employee, null,
                ['payroll-staffing.show', ['sheet' => $line->sheet_id], 'Mở cơ cấu', 'view-payroll-staffing'], null, null, (int) $branchOf->get($line->sheet_id));
        }
    }
}
