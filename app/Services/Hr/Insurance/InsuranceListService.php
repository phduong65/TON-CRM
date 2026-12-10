<?php

namespace App\Services\Hr\Insurance;

use App\Models\InsuranceChangeReport;
use App\Models\InsuranceMonthlyLine;
use App\Models\PayrollLine;
use App\Models\PayrollPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Danh sách đóng BHXH theo tháng. Chỉ SAO CHÉP số đã có trên bảng lương đã chốt (payroll_lines.insurance_breakdown và các cột) sang
 * insurance_monthly_lines, rồi cộng theo quỹ. Không có công thức tiền bảo hiểm nào ở đây: số liệu luôn khớp bảng lương.
 */
class InsuranceListService
{
    /** Quỹ => cột phần người lao động / phần công ty (null = quỹ đó không có phần của bên ấy). */
    public const FUNDS = [
        'sickness' => ['label' => 'Ốm đau, thai sản', 'employee' => null, 'employer' => 'er_sickness'],
        'retirement' => ['label' => 'Hưu trí, tử tuất', 'employee' => 'emp_retirement', 'employer' => 'er_retirement'],
        'health' => ['label' => 'Bảo hiểm y tế', 'employee' => 'emp_health', 'employer' => 'er_health'],
        'unemployment' => ['label' => 'Bảo hiểm thất nghiệp', 'employee' => 'emp_unemployment', 'employer' => 'er_unemployment'],
        'occupational' => ['label' => 'Tai nạn lao động, bệnh nghề nghiệp', 'employee' => null, 'employer' => 'er_occupational'],
        'union' => ['label' => 'Kinh phí công đoàn', 'employee' => null, 'employer' => 'er_union_fund'],
    ];

    public function __construct(private readonly InsuranceChangeDetector $detector, private readonly C12ReconciliationService $reconciler) {}

    /** Tạo lại danh sách của kỳ đã chốt (xoá rồi tạo, trong một transaction). Trả số dòng. Kỳ đang mở thì không làm gì. */
    public function materialize(PayrollPeriod $period): int
    {
        return DB::transaction(function () use ($period) {
            $p = PayrollPeriod::query()->lockForUpdate()->find($period->id);
            if (! $p || ! $p->isFrozen()) {
                return 0;
            }
            InsuranceMonthlyLine::query()->where('period_id', $p->id)->delete();

            $now = now();
            $rows = PayrollLine::query()->where('period_id', $p->id)->orderBy('id')->get()
                ->map(fn (PayrollLine $line) => $this->row($p, $line) + ['created_at' => $now, 'updated_at' => $now])->all();
            foreach (array_chunk($rows, 200) as $chunk) {
                InsuranceMonthlyLine::query()->insert($chunk);
            }

            $this->detector->detect($p);
            $this->detector->redetectNextMonth($p);
            $this->reconciler->refresh((int) $p->branch_id, $p->period_start->toDateString());

            return count($rows);
        }, 3);
    }

    /** Kỳ được mở lại: bỏ danh sách tháng đó và các biến động chưa báo của tháng đó (biến động đã báo thì giữ làm lịch sử). */
    public function forget(PayrollPeriod $period): void
    {
        DB::transaction(function () use ($period) {
            // Khoá kỳ rồi mới xoá; nếu kỳ đã được chốt lại (đua với lần chốt mới) thì không xoá danh sách mới dựng.
            $locked = PayrollPeriod::query()->lockForUpdate()->find($period->id);
            if (! $locked || $locked->isFrozen()) {
                return;
            }
            InsuranceMonthlyLine::query()->where('period_id', $period->id)->delete();
            // Chỉ xoá biến động chưa từng báo; bản đã/đang chờ báo bổ sung là lịch sử gửi cơ quan BHXH nên giữ lại.
            InsuranceChangeReport::query()->where('branch_id', $period->branch_id)->where('period_start', $period->period_start->toDateString())
                ->whereNull('reported_at')->whereNull('previously_reported_at')->where('resubmit_required', false)->delete();
            $this->detector->redetectNextMonth($period);
            $this->reconciler->refresh((int) $period->branch_id, $period->period_start->toDateString());
        });
    }

    /** @return array<string, mixed> một dòng insurance_monthly_lines (số nguyên đồng, sao chép từ dòng lương) */
    private function row(PayrollPeriod $period, PayrollLine $line): array
    {
        $breakdown = (array) ($line->insurance_breakdown ?? []);
        $employee = (array) ($breakdown['employee'] ?? []);
        $employer = (array) ($breakdown['employer'] ?? []);
        $contributes = $line->is_insured && $line->insurance_skip_reason === null && $breakdown !== [];
        $int = fn (mixed $v): int => (int) round((float) $v);

        $empRetirement = $int($employee['retirement'] ?? 0);
        $empHealth = $int($employee['health'] ?? 0);
        $empUnemployment = $int($employee['unemployment'] ?? 0);
        $erSickness = $int($employer['sickness_maternity'] ?? 0);
        $erRetirement = $int($employer['retirement'] ?? 0);
        $erOccupational = $int($employer['occupational'] ?? 0);
        $erHealth = $int($employer['health'] ?? 0);
        $erUnemployment = $int($employer['unemployment'] ?? 0);
        $employeeTotal = $empRetirement + $empHealth + $empUnemployment;
        $employerTotal = $erSickness + $erRetirement + $erOccupational + $erHealth + $erUnemployment;

        return [
            'period_id' => $period->id, 'payroll_line_id' => $line->id, 'employee_id' => $line->employee_id,
            'branch_id' => $line->branch_id ?: $period->branch_id, 'period_start' => $period->period_start->toDateString(),
            'insured_salary' => $contributes ? $line->money('insured_salary') : 0,
            'base_social' => $contributes ? $int($breakdown['social_base'] ?? 0) : 0,
            'base_unemployment' => $contributes ? $int($breakdown['unemployment_base'] ?? 0) : 0,
            'emp_retirement' => $empRetirement, 'emp_health' => $empHealth, 'emp_unemployment' => $empUnemployment,
            'er_sickness' => $erSickness, 'er_retirement' => $erRetirement, 'er_occupational' => $erOccupational,
            'er_health' => $erHealth, 'er_unemployment' => $erUnemployment,
            // Kinh phí công đoàn lấy theo cột của dòng lương (vẫn có khi bị bỏ qua vì nghỉ không lương).
            'er_union_fund' => $line->money('union_fund'),
            'employee_total' => $employeeTotal, 'employer_total' => $employerTotal, 'total' => $employeeTotal + $employerTotal,
            'is_insured' => $contributes,
            'skip_reason' => $contributes ? null : ($line->insurance_skip_reason ?: ($line->is_insured ? 'no_breakdown' : 'not_insured')),
            'change_type' => 'none', 'previous_insured_salary' => null,
        ];
    }

    /**
     * Tổng theo quỹ của tập dòng (chỉ cộng, một query). Mỗi quỹ có phần người lao động, phần công ty và tổng.
     * Tổng chung KHÔNG gồm kinh phí công đoàn (không nộp cho cơ quan BHXH).
     *
     * @param  Builder<InsuranceMonthlyLine>  $query
     * @return array{funds: array<string, array{label: string, employee: int, employer: int, total: int}>, employee: int, employer: int, total: int, headcount: int, insured_salary_fund: int, union: int}
     */
    public function fundTotals(Builder $query): array
    {
        $columns = [];
        foreach (self::FUNDS as $fund) {
            foreach (['employee', 'employer'] as $side) {
                if ($fund[$side]) {
                    $columns[$fund[$side]] = true;
                }
            }
        }
        $select = ['COUNT(*) as headcount', 'COALESCE(SUM(insured_salary), 0) as insured_salary_fund'];
        foreach (array_keys($columns) as $column) {
            $select[] = "COALESCE(SUM({$column}), 0) as {$column}";
        }
        $row = (clone $query)->where('is_insured', true)->reorder()->selectRaw(implode(', ', $select))->toBase()->first();
        // Kinh phí công đoàn vẫn phát sinh với người bị bỏ qua vì nghỉ không lương: cộng trên MỌI dòng của tập, không lọc is_insured.
        $unionTotal = (int) round((float) (clone $query)->reorder()->toBase()->sum('er_union_fund'));

        $funds = [];
        $employee = 0;
        $employer = 0;
        foreach (self::FUNDS as $code => $fund) {
            $e = $fund['employee'] ? (int) round((float) $row->{$fund['employee']}) : 0;
            $c = $code === 'union' ? $unionTotal : ($fund['employer'] ? (int) round((float) $row->{$fund['employer']}) : 0);
            $funds[$code] = ['label' => $fund['label'], 'employee' => $e, 'employer' => $c, 'total' => $e + $c];
            if ($code !== 'union') {
                $employee += $e;
                $employer += $c;
            }
        }

        return ['funds' => $funds, 'employee' => $employee, 'employer' => $employer, 'total' => $employee + $employer,
            'headcount' => (int) $row->headcount, 'insured_salary_fund' => (int) round((float) $row->insured_salary_fund), 'union' => $funds['union']['total']];
    }
}
