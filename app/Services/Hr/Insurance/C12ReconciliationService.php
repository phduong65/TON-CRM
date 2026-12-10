<?php

namespace App\Services\Hr\Insurance;

use App\Models\InsuranceC12Record;
use App\Models\InsuranceChangeReport;
use App\Models\InsuranceMonthlyLine;
use App\Services\Hr\Payroll\PayrollParameterResolver;

/**
 * Đối soát số liệu mẫu C12 (nhập tay) với tổng các dòng danh sách đóng BHXH của tháng: số lao động, quỹ lương đóng, số phải đóng.
 * Sai lệch cho phép lấy từ tham số insurance.c12_tolerance; chưa đặt thì KHÔNG đối soát (không dùng mặc định).
 */
class C12ReconciliationService
{
    public const FIELDS = [
        'headcount' => 'Số lao động tham gia',
        'insured_salary_fund' => 'Quỹ lương đóng bảo hiểm',
        'amount_due' => 'Số tiền phải đóng',
    ];

    public function __construct(private readonly PayrollParameterResolver $resolver) {}

    /**
     * @return array{status: string, message: ?string, tolerance: ?int, checks: array<string, array<string, mixed>>, mismatches: array<int, array<string, mixed>>, unreported: array<int, array<string, mixed>>, debt: bool}
     */
    public function compare(InsuranceC12Record $record): array
    {
        $month = $record->period_start->toDateString();
        $branchId = (int) $record->branch_id;
        $base = InsuranceMonthlyLine::query()->frozenPeriod()->where('branch_id', $branchId)->where('period_start', $month);
        $hasLines = (clone $base)->exists();
        $system = (clone $base)->where('is_insured', true)->selectRaw('COUNT(*) as n, COALESCE(SUM(insured_salary), 0) as fund, COALESCE(SUM(total), 0) as due')->toBase()->first();
        $resolved = $this->resolver->resolveAvailable(['insurance.c12_tolerance'], $branchId, $month)['insurance.c12_tolerance'] ?? null;
        $tolerance = $resolved !== null && is_numeric($resolved->value) ? (int) $resolved->value : null;

        $systemValues = ['headcount' => (int) $system->n, 'insured_salary_fund' => $this->whole($system->fund), 'amount_due' => $this->whole($system->due)];
        $checks = [];
        $mismatches = [];
        foreach (self::FIELDS as $field => $label) {
            $c12 = $field === 'headcount' ? (int) $record->headcount : $this->whole($record->{$field});
            $diff = $c12 - $systemValues[$field];
            $ok = $tolerance === null || ! $hasLines ? null : ($field === 'headcount' ? $diff === 0 : abs($diff) <= $tolerance);
            $checks[$field] = ['label' => $label, 'c12' => $c12, 'system' => $systemValues[$field], 'diff' => $diff, 'ok' => $ok];
            if ($ok === false) {
                $mismatches[] = ['field' => $field, 'label' => $label, 'c12' => $c12, 'system' => $systemValues[$field], 'diff' => $diff];
            }
        }

        $message = null;
        if (! $hasLines) {
            $status = 'unchecked';
            $message = 'Bảng lương tháng này chưa chốt nên chưa có số liệu hệ thống để đối soát.';
        } elseif ($tolerance === null) {
            $status = 'unchecked';
            $message = 'Chưa đặt ngưỡng chênh lệch cho đối soát C12 (tham số insurance.c12_tolerance), nên chưa đối soát.';
        } else {
            $status = $mismatches === [] ? 'matched' : 'mismatched';
        }

        // Người có đóng bảo hiểm trên hệ thống nhưng biến động "báo tăng" chưa được đánh dấu đã báo cơ quan BHXH.
        $unreported = InsuranceChangeReport::query()->with('employee:id,code,name')->where('branch_id', $branchId)->where('change_type', 'new')
            ->whereNull('reported_at')->where('period_start', '<=', $month)
            // Bản ghi đang chờ xử lý vì "không còn đúng" không phải là người cần báo tăng.
            ->where(fn ($q) => $q->where('resubmit_required', false)->orWhere('resubmit_reason', '!=', 'invalid'))->orderBy('period_start')->orderBy('id')->limit(200)->get()
            ->map(fn ($r) => ['employee_id' => $r->employee_id, 'code' => $r->employee?->code, 'name' => $r->employee?->name, 'period_start' => $r->period_start->toDateString()])->all();

        return ['status' => $status, 'message' => $message, 'tolerance' => $tolerance, 'checks' => $checks, 'mismatches' => $mismatches,
            'unreported' => $unreported, 'debt' => $record->hasDebt()];
    }

    /** Đối soát và ghi kết quả vào bản ghi. */
    public function reconcile(InsuranceC12Record $record): array
    {
        $result = $this->compare($record);
        $record->forceFill(['match_status' => $result['status'], 'mismatches' => $result['mismatches'] ?: null])->save();

        return $result;
    }

    /** Đối soát lại C12 của chi nhánh và tháng (khi danh sách đóng BHXH của tháng đổi). */
    public function refresh(int $branchId, string $month): void
    {
        $record = InsuranceC12Record::query()->where('branch_id', $branchId)->where('period_start', $month)->first();
        if ($record) {
            $this->reconcile($record);
        }
    }

    private function whole(mixed $value): int
    {
        return (int) round((float) $value);
    }
}
