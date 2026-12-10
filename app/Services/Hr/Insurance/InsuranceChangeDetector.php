<?php

namespace App\Services\Hr\Insurance;

use App\Models\InsuranceChangeReport;
use App\Models\InsuranceMonthlyLine;
use App\Models\PayrollPeriod;
use Illuminate\Support\Facades\DB;

/**
 * So danh sách đóng BHXH của tháng với tháng trước (kỳ đã chốt) cùng chi nhánh để tìm biến động cần báo cơ quan BHXH:
 * new (có đóng tháng này, tháng trước không), stop (ngược lại), adjust (lương đóng đổi).
 * Chưa có danh sách tháng trước thì không có mốc so sánh nên không phát sinh biến động nào.
 *
 * Biến động ĐÃ BÁO mà sau khi tính lại số liệu đổi (hoặc không còn đúng) thì chuyển sang "cần báo bổ sung" (resubmit_required) trên cùng bản ghi
 * (khoá duy nhất là chi nhánh + nhân viên + tháng + loại); thông tin lần báo cũ (thời điểm, người, số tham chiếu, số lương đã khai) giữ ở previous*.
 * Bản ghi từng được báo không bao giờ bị xoá tự động. Lý do "invalid" sau khi HR báo xong thành "invalid_resolved" (đã xử lý, không đánh dấu lại).
 */
class InsuranceChangeDetector
{
    public function detect(PayrollPeriod $period): void
    {
        DB::transaction(function () use ($period) {
            $branchId = $period->branch_id ? (int) $period->branch_id : null;
            $start = $period->period_start->copy()->startOfMonth();
            $current = InsuranceMonthlyLine::query()->where('period_id', $period->id)->get();
            // Mốc so sánh chỉ lấy từ kỳ đã chốt: kỳ tháng trước đã mở lại mà dòng cũ còn sót không được dùng.
            $previous = InsuranceMonthlyLine::query()->frozenPeriod()->where('branch_id', $branchId)->where('period_start', $start->copy()->subMonthNoOverflow()->toDateString())->get()->keyBy('employee_id');

            // Luôn xoá dấu vết so sánh cũ rồi gán lại (tháng trước có thể vừa bị mở lại).
            InsuranceMonthlyLine::query()->where('period_id', $period->id)->update(['change_type' => 'none', 'previous_insured_salary' => null]);

            $wanted = [];
            if ($previous->isNotEmpty()) {
                $ids = ['new' => [], 'stop' => [], 'adjust' => []];
                $priors = [];
                foreach ($current as $line) {
                    $before = $previous->get($line->employee_id);
                    $wasInsured = (bool) $before?->is_insured;
                    $type = null;
                    if ($line->is_insured && ! $wasInsured) {
                        $type = 'new';
                        $wanted[$line->employee_id.'|new'] = [$line->employee_id, 'new', null, $line->insured_salary];
                    } elseif (! $line->is_insured && $wasInsured) {
                        $type = 'stop';
                        $wanted[$line->employee_id.'|stop'] = [$line->employee_id, 'stop', $before->insured_salary, null];
                    } elseif ($line->is_insured && $wasInsured && $this->whole($line->insured_salary) !== $this->whole($before->insured_salary)) {
                        $type = 'adjust';
                        $wanted[$line->employee_id.'|adjust'] = [$line->employee_id, 'adjust', $before->insured_salary, $line->insured_salary];
                    }
                    if ($type) {
                        $ids[$type][] = $line->id;
                    }
                    if ($before) {
                        $priors[$line->id] = $this->whole($before->insured_salary);
                    }
                }
                foreach ($ids as $type => $lineIds) {
                    foreach (array_chunk($lineIds, 500) as $chunk) {
                        InsuranceMonthlyLine::query()->whereIn('id', $chunk)->update(['change_type' => $type]);
                    }
                }
                foreach (array_chunk($priors, 500, true) as $chunk) {
                    $cases = implode(' ', array_fill(0, count($chunk), 'WHEN ? THEN ?'));
                    $bindings = [];
                    foreach ($chunk as $lineId => $salary) {
                        array_push($bindings, $lineId, $salary);
                    }
                    DB::update("UPDATE insurance_monthly_lines SET previous_insured_salary = CASE id {$cases} END WHERE id IN (".implode(',', array_fill(0, count($chunk), '?')).')',
                        array_merge($bindings, array_keys($chunk)));
                }
                // Đang đóng tháng trước nhưng không còn dòng lương nào tháng này (rời cơ cấu): báo giảm.
                $present = $current->pluck('employee_id')->flip();
                foreach ($previous as $employeeId => $before) {
                    if ($before->is_insured && ! $present->has($employeeId)) {
                        $wanted[$employeeId.'|stop'] = [(int) $employeeId, 'stop', $before->insured_salary, null];
                    }
                }
            }

            $this->sync($branchId, $start->toDateString(), $wanted, $previous->isNotEmpty());
        });
    }

    /** Khi tháng N được tính lại, biến động của tháng N+1 (nếu đã có danh sách) phải so lại với tháng N mới. */
    public function redetectNextMonth(PayrollPeriod $period): void
    {
        $next = PayrollPeriod::query()->where('branch_id', $period->branch_id)
            ->where('period_start', $period->period_start->copy()->startOfMonth()->addMonthNoOverflow()->toDateString())->first();
        if ($next && $next->isFrozen() && InsuranceMonthlyLine::query()->where('period_id', $next->id)->exists()) {
            $this->detect($next);
        }
    }

    /**
     * Đồng bộ biến động của (chi nhánh, tháng) với kết quả so sánh. Bản ghi từng được báo hoặc đang chờ báo bổ sung KHÔNG BAO GIỜ bị xoá.
     * Mọi ghi đều theo lô (số query cố định). Thứ tự: chuyển sang cần báo bổ sung (copy số đã khai) → khôi phục → ghi số mới → xoá.
     *
     * @param  array<string, array{0: int, 1: string, 2: mixed, 3: mixed}>  $wanted
     */
    private function sync(?int $branchId, string $month, array $wanted, bool $hasBaseline): void
    {
        // Khoá các bản ghi hiện có để chạy đua với "đánh dấu đã báo" không xoá nhầm biến động vừa được báo.
        $existing = InsuranceChangeReport::query()->where('branch_id', $branchId)->where('period_start', $month)->lockForUpdate()->get()->keyBy(fn ($r) => $r->employee_id.'|'.$r->change_type);
        $now = now();
        $creates = [];
        $numbers = [];   // id => [from, to] cần ghi số mới
        $resubmit = ['changed' => [], 'invalid' => []];
        $restore = [];   // đúng trở lại với đúng số đã khai: trả về trạng thái đã báo
        $toChanged = []; // đang invalid, đúng trở lại nhưng số khác: lý do đổi thành changed
        $deletes = [];
        $log = [];

        foreach ($wanted as $key => [$employeeId, $type, $from, $to]) {
            $report = $existing->get($key);
            if (! $report) {
                $creates[] = ['branch_id' => $branchId, 'employee_id' => $employeeId, 'period_start' => $month, 'change_type' => $type, 'from_salary' => $from, 'to_salary' => $to,
                    'created_at' => $now, 'updated_at' => $now];

                continue;
            }
            if ($report->resubmit_required && $report->previously_reported_at && $this->sameNumbers($report->previous_from_salary, $report->previous_to_salary, $from, $to)) {
                $restore[] = $report->id;

                continue;
            }
            if ($this->sameNumbers($report->from_salary, $report->to_salary, $from, $to)) {
                continue;
            }
            $numbers[$report->id] = [$from, $to];
            if ($report->isReported()) {
                $resubmit['changed'][] = $report->id;
                $log[] = $this->logRow($report);
            } elseif ($report->resubmit_required && $report->resubmit_reason === 'invalid') {
                $toChanged[] = $report->id;
            }
            // Đang chờ báo bổ sung (changed) hoặc chưa từng báo: chỉ cập nhật số, không ghi chú lặp mỗi lần tính lại.
        }
        foreach ($existing as $key => $report) {
            if (isset($wanted[$key])) {
                continue;
            }
            if (! $report->isProtected()) {
                $deletes[] = $report->id;
            } elseif ($report->isReported() && $hasBaseline && $report->resubmit_reason !== 'invalid_resolved') {
                $resubmit['invalid'][] = $report->id;
                $log[] = $this->logRow($report);
            }
        }

        foreach (array_chunk($creates, 200) as $chunk) {
            InsuranceChangeReport::query()->insert($chunk);
        }
        foreach ($resubmit as $reason => $ids) {
            foreach (array_chunk($ids, 500) as $chunk) {
                // Chuyển lần báo hiện tại (kể cả số lương đã khai) sang previous* bằng copy cột TRONG cùng câu lệnh, TRƯỚC khi ghi số mới.
                InsuranceChangeReport::query()->whereIn('id', $chunk)->whereNotNull('reported_at')->update([
                    'previously_reported_at' => DB::raw('reported_at'), 'previously_reported_by' => DB::raw('reported_by'), 'previous_reference_no' => DB::raw('reference_no'),
                    'previous_from_salary' => DB::raw('from_salary'), 'previous_to_salary' => DB::raw('to_salary'),
                    'resubmit_required' => true, 'resubmit_reason' => $reason, 'reported_at' => null, 'reported_by' => null, 'updated_at' => $now,
                ]);
            }
        }
        foreach (array_chunk($restore, 500) as $chunk) {
            InsuranceChangeReport::query()->whereIn('id', $chunk)->where('resubmit_required', true)->update([
                'reported_at' => DB::raw('previously_reported_at'), 'reported_by' => DB::raw('previously_reported_by'), 'reference_no' => DB::raw('previous_reference_no'),
                'from_salary' => DB::raw('previous_from_salary'), 'to_salary' => DB::raw('previous_to_salary'),
                'resubmit_required' => false, 'resubmit_reason' => null, 'updated_at' => $now,
            ]);
        }
        foreach (array_chunk($toChanged, 500) as $chunk) {
            InsuranceChangeReport::query()->whereIn('id', $chunk)->update(['resubmit_reason' => 'changed', 'updated_at' => $now]);
        }
        $this->writeNumbers($numbers);
        foreach (array_chunk($deletes, 500) as $chunk) {
            InsuranceChangeReport::query()->whereIn('id', $chunk)->whereNull('reported_at')->whereNull('previously_reported_at')->where('resubmit_required', false)->delete();
        }
        if ($log !== []) {
            // Một dòng nhật ký cho cả lô, giữ nguyên thông tin lần báo cũ (không ghi số tiền).
            activity()->useLog('insurance')->withProperties(['branch_id' => $branchId, 'period_start' => $month, 'items' => $log])->log('reopened_insurance_changes');
        }
    }

    private function sameNumbers(mixed $fromA, mixed $toA, mixed $fromB, mixed $toB): bool
    {
        return ($fromA === null) === ($fromB === null) && ($toA === null) === ($toB === null)
            && $this->whole($fromA) === $this->whole($fromB) && $this->whole($toA) === $this->whole($toB);
    }

    /** @return array<string, mixed> */
    private function logRow(InsuranceChangeReport $report): array
    {
        return ['id' => $report->id, 'employee_id' => $report->employee_id, 'change_type' => $report->change_type, 'reported_at' => $report->reported_at?->toDateTimeString(),
            'reported_by' => $report->reported_by, 'reference_no' => $report->reference_no];
    }

    /** @param array<int, array{0: mixed, 1: mixed}> $numbers id => [from, to]; cập nhật theo lô bằng CASE. */
    private function writeNumbers(array $numbers): void
    {
        foreach (array_chunk($numbers, 300, true) as $chunk) {
            $fromCases = $toCases = implode(' ', array_fill(0, count($chunk), 'WHEN ? THEN ?'));
            $bindings = [];
            foreach ($chunk as $id => [$from]) {
                array_push($bindings, $id, $from);
            }
            foreach ($chunk as $id => [, $to]) {
                array_push($bindings, $id, $to);
            }
            $ids = array_keys($chunk);
            DB::update("UPDATE insurance_change_reports SET from_salary = CASE id {$fromCases} END, to_salary = CASE id {$toCases} END, updated_at = ? WHERE id IN ("
                .implode(',', array_fill(0, count($ids), '?')).')', array_merge($bindings, [now()->toDateTimeString()], $ids));
        }
    }

    private function whole(mixed $value): int
    {
        return (int) round((float) $value);
    }
}
