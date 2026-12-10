<?php

namespace App\Services\Hr\Payroll;

use App\Models\PayrollPeriod;
use App\Models\User;

/** Quỹ lương vài tháng gần nhất cho Bảng điều hành nhân sự. Chỉ kỳ đã chốt trở lên; 1 query gộp. */
class PayrollSummaryService
{
    public function __construct(private readonly PayrollAccess $access) {}

    /**
     * @return array{months: array<int, array<string, mixed>>, has_unverified: bool}
     */
    public function lastMonths(User $user, ?int $branchId, int $months = 3): array
    {
        $visible = $this->access->branchIds($user);
        $since = now()->startOfMonth()->subMonthsNoOverflow($months)->toDateString();
        $periods = PayrollPeriod::query()->whereIn('status', PayrollPeriod::FROZEN_STATUSES)->whereDate('period_start', '>=', $since)
            ->when($visible !== null, fn ($q) => $q->whereIn('branch_id', $visible))
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->orderByDesc('period_start')->get(['id', 'branch_id', 'period_start', 'totals', 'uses_unverified_parameters']);

        $byMonth = $periods->groupBy(fn ($p) => $p->period_start->format('Y-m'))->sortKeysDesc()->take($months)->sortKeys();
        $out = [];
        $previous = null;
        $unverified = false;
        foreach ($byMonth as $month => $group) {
            $sum = fn (string $key) => (int) $group->sum(fn ($p) => (int) ($p->totals[$key] ?? 0));
            $cost = $sum('total_cost');
            $out[] = [
                'month' => $month, 'label' => substr($month, 5, 2).'/'.substr($month, 0, 4), 'headcount' => $sum('headcount'), 'total_cost' => $cost,
                'gross' => $sum('gross'), 'net' => $sum('net'),
                'deductions' => $sum('insurance_employee') + $sum('pit') + $sum('deductions_after_tax'),
                'change_pct' => $previous && $previous > 0 ? round(($cost - $previous) * 100 / $previous, 1) : null,
                'by_branch' => $group->map(fn ($p) => ['branch_id' => (int) $p->branch_id, 'total_cost' => (int) ($p->totals['total_cost'] ?? 0)])->values()->all(),
                'structure' => [
                    'salary' => $sum('base_pay') + $sum('ot_pay') + $sum('night_pay'),
                    'allowance' => $sum('allowance_total'),
                    'kpi_bonus' => $sum('kpi') + $sum('bonus'),
                    'employer' => $sum('insurance_employer') + $sum('union_fund'),
                ],
            ];
            $previous = $cost;
            $unverified = $unverified || $group->contains(fn ($p) => $p->uses_unverified_parameters);
        }

        return ['months' => $out, 'has_unverified' => $unverified];
    }
}
