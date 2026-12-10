<?php

namespace App\Services\Hr\Payroll\Calculation;

use DomainException;

/**
 * Bộ tính lương THUẦN: không truy cập DB, không đọc đồng hồ; cùng đầu vào luôn cho cùng kết quả.
 * Mọi tham số theo luật nằm trong $input->params và được đọc qua ParamBag (thiếu thì ném MissingPayrollParameter).
 * Kỳ không còn "open" tuyệt đối không được gọi lớp này: số liệu đã chốt lấy từ cột đã lưu.
 *
 * Ký hiệu: S công chuẩn, P công hưởng lương, W công đi làm thường, HW công đi làm ngày lễ, PL nghỉ phép có lương,
 * H ngày lễ có lương áp dụng, UL nghỉ không lương (không gồm ốm), IL nghỉ ốm.
 * Mọi khoản tiền làm tròn MỘT lần (half-up) theo payroll.rounding_unit; tổng là cộng các khoản đã làm tròn.
 */
final class PayrollCalculator
{
    public const VERSION = '1.0';

    public function __construct(private readonly InsuranceCalculator $insurance = new InsuranceCalculator, private readonly PitCalculator $pit = new PitCalculator) {}

    public function calculate(PayrollInput $in): PayrollResult
    {
        $p = new ParamBag($in->params, $in->branchId, $in->periodStart);
        $unit = $p->int('payroll.rounding_unit');
        if ($unit < 1) {
            throw new DomainException('Đơn vị làm tròn phải >= 1.');
        }
        $S = Fraction::parse($in->standardDays);
        $stdHours = Fraction::parse($in->standardHours);
        if (! $S->isPositive() || ! $stdHours->isPositive()) {
            throw new DomainException('Chưa xác định số ngày công chuẩn hoặc số giờ làm mỗi ngày.');
        }
        $zero = Fraction::zero();
        $at = fn (string $key): Fraction => Fraction::parse($in->attendance[$key] ?? '0');

        // 1) Công: tách phần công quy đổi từ tăng ca để không trả hai lần.
        $W = $at('actual_workdays')->sub($at('ot_workdays_normal'))->sub($at('ot_workdays_rest'))->max($zero);
        if (isset($in->attendance['override_worked_days'])) {
            $W = Fraction::parse($in->attendance['override_worked_days']);
        }
        $HW = $at('holiday_workdays')->sub($at('ot_workdays_holiday'))->max($zero);
        $PL = $at('paid_leave_days');
        $H = $at('holiday_applicable_days');
        $IL = $at('leave_sick');
        $UL = $at('unpaid_leave_days')->sub($IL)->max($zero);
        $P = isset($in->attendance['override_paid_days']) ? Fraction::parse($in->attendance['override_paid_days']) : $W->add($PL)->add($H);
        $workedHours = $at('worked_hours');
        $otNormal = $at('ot_hours_normal');
        $otRest = $at('ot_hours_rest');
        $otHoliday = $at('ot_hours_holiday');
        $holidayWorkedHours = $at('holiday_worked_hours');
        $nightHours = $at('night_hours');

        $hourly = $in->payBasis === 'hourly';
        $base = Fraction::of($in->baseSalary);
        // 2) Lương theo ngày công (hoặc theo giờ).
        $basePay = $hourly
            ? Fraction::of($in->hourlyRate)->mul($workedHours)->roundTo($unit)
            : $base->mul($P)->div($S)->roundTo($unit);
        // Đơn giá giờ: lương tháng / công chuẩn / giờ mỗi ngày, hoặc đơn giá giờ.
        $hourRate = $hourly ? Fraction::of($in->hourlyRate) : $base->div($S)->div($stdHours);

        // 3) Tăng ca.
        $holidayHours = $otHoliday->add($holidayWorkedHours);
        $weighted = $zero;
        foreach ([[$otNormal, 'ot.rate_normal'], [$otRest, 'ot.rate_rest'], [$holidayHours, 'ot.rate_holiday']] as [$hours, $key]) {
            if ($hours->isPositive()) {
                $weighted = $weighted->add($hours->mul($p->rate($key)));
            }
        }
        $totalOtHours = $otNormal->add($otRest)->add($holidayHours);
        $otPay = $totalOtHours->isPositive() ? $hourRate->mul($weighted)->roundTo($unit) : 0;
        $premiumExempt = 0;
        if ($otPay > 0 && $p->bool('pit.exempt_ot_premium')) {
            // Phần phụ trội = đơn giá giờ x (giờ quy đổi - giờ thực), làm tròn MỘT lần.
            $premiumExempt = max(0, $hourRate->mul($weighted->sub($totalOtHours))->roundTo($unit));
        }

        // 4) Phụ cấp ban đêm.
        $nightPay = 0;
        $nightExempt = 0;
        if ($in->nightPremiumEnabled && $nightHours->isPositive()) {
            $nightPay = $hourRate->mul($nightHours)->mul($p->rate('night.premium_rate'))->roundTo($unit);
            $nightExempt = $nightPay > 0 && $p->bool('pit.exempt_ot_premium') ? $nightPay : 0;
        }

        // 5, 6) Phụ cấp, KPI, thưởng, khấu trừ.
        $ctx = ['W' => $W, 'HW' => $HW, 'P' => $P, 'S' => $S, 'unit' => $unit, 'insured' => $in->insuredSalary,
            'E' => $in->employmentDays < $in->calendarDays ? Fraction::of(max(0, $in->employmentDays), $in->calendarDays) : Fraction::of(1)];
        $sums = ['allowance' => 0, 'taxable_allowance' => 0, 'exempt_allowance' => 0, 'kpi' => 0, 'bonus' => 0, 'deduction' => 0];
        $items = [];
        foreach ($in->items as $raw) {
            $item = $this->normalizeItem($raw);
            $row = $this->computeItem($item, $ctx, $in);
            $items[] = $row;
            if ($row['group'] === 'deduction') {
                $sums['deduction'] += $row['amount'];
            } elseif ($row['group'] === 'kpi') {
                $sums['kpi'] += $row['amount'];
            } elseif ($row['group'] === 'bonus') {
                $sums['bonus'] += $row['amount'];
            } else {
                $sums['allowance'] += $row['amount'];
                $sums['taxable_allowance'] += $row['taxable_amount'];
                $sums['exempt_allowance'] += $row['exempt_amount'];
            }
        }

        // 7) Tổng thu nhập.
        $gross = $basePay + $otPay + $nightPay + $sums['allowance'] + $sums['kpi'] + $sums['bonus'];

        // 8) Bảo hiểm.
        $ins = $this->insurance->calculate($p, $in->isInsured, $in->insuredSalary, $in->wageRegion, $UL->add($IL), $unit);

        // 9, 10) Giảm trừ, thu nhập miễn thuế, chịu thuế.
        $exemptIncome = $sums['exempt_allowance'] + $premiumExempt + $nightExempt;
        $taxableIncome = $gross - $exemptIncome;
        $family = 0;
        $assessable = $taxableIncome;
        $pit = 0;
        // 11) Thuế TNCN.
        if ($in->pitMethod === 'progressive') {
            $family = $this->pit->familyDeduction($p, $in->dependentsCount);
            $assessable = max(0, $taxableIncome - $ins['employee'] - $family);
            $pit = $this->pit->progressive($p, $assessable, $unit);
        } elseif ($in->pitMethod === 'flat') {
            $pit = $this->pit->flat($p, $taxableIncome, $in->hasCommitment08, $unit);
        }

        // 12) Thực lĩnh, chi phí công ty.
        $net = $gross - $ins['employee'] - $pit - $sums['deduction'];
        $totalCost = $gross + $ins['employer'] + $ins['union_fund'];

        $warnings = [];
        if ($net < 0) {
            $warnings[] = 'net_negative';
        }

        return new PayrollResult([
            'standard_days' => $S->toFixed(2), 'worked_days' => $W->toFixed(2), 'holiday_worked_days' => $HW->toFixed(2), 'paid_leave_days' => $PL->toFixed(2),
            'holiday_days' => $H->toFixed(2), 'unpaid_leave_days' => $UL->toFixed(2), 'insurance_leave_days' => $IL->toFixed(2), 'paid_days' => $P->toFixed(2),
            'worked_hours' => $workedHours->toFixed(2), 'ot_hours_normal' => $otNormal->toFixed(2), 'ot_hours_rest' => $otRest->toFixed(2),
            'ot_hours_holiday' => $otHoliday->toFixed(2), 'night_hours' => $nightHours->toFixed(2),
            'base_salary' => $in->baseSalary, 'insured_salary' => $in->insuredSalary, 'base_pay' => $basePay, 'ot_pay' => $otPay, 'night_pay' => $nightPay,
            'allowance_total' => $sums['allowance'], 'taxable_allowance' => $sums['taxable_allowance'], 'exempt_allowance' => $sums['exempt_allowance'],
            'kpi' => $sums['kpi'], 'bonus' => $sums['bonus'], 'gross' => $gross, 'exempt_income' => $exemptIncome, 'taxable_income' => $taxableIncome,
            'insurance_employee' => $ins['employee'], 'family_deduction' => $family, 'assessable_income' => $assessable, 'pit' => $pit,
            'deductions_after_tax' => $sums['deduction'], 'net' => $net, 'insurance_employer' => $ins['employer'], 'union_fund' => $ins['union_fund'],
            'total_cost' => $totalCost, 'dependents_count' => $in->dependentsCount, 'pit_method' => $in->pitMethod, 'is_insured' => $in->isInsured,
            'insurance_skip_reason' => $ins['skip_reason'], 'insurance_breakdown' => $ins['breakdown'], 'warnings' => $warnings,
            'items' => $items, 'used_params' => $p->usedKeys(), 'calculator_version' => self::VERSION,
        ]);
    }

    /** Điền giá trị mặc định cho cấu hình một khoản. @param array<string, mixed> $i @return array<string, mixed> */
    public static function normalizeItem(array $i): array
    {
        return [
            'code' => (string) $i['code'], 'name' => (string) ($i['name'] ?? $i['code']), 'group' => (string) ($i['group'] ?? 'allowance'),
            'calc_type' => (string) ($i['calc_type'] ?? 'fixed_monthly'), 'day_basis' => (string) ($i['day_basis'] ?? 'worked'),
            'amount' => (int) ($i['amount'] ?? 0), 'rate' => isset($i['rate']) && $i['rate'] !== '' ? (string) $i['rate'] : null,
            'attendance_threshold_pct' => isset($i['attendance_threshold_pct']) && $i['attendance_threshold_pct'] !== '' ? (string) $i['attendance_threshold_pct'] : null,
            'prorate_partial_month' => (bool) ($i['prorate_partial_month'] ?? true), 'is_taxable' => (bool) ($i['is_taxable'] ?? true),
            'tax_exempt_cap' => isset($i['tax_exempt_cap']) && $i['tax_exempt_cap'] !== null ? (int) $i['tax_exempt_cap'] : null,
            'counts_for_insurance' => (bool) ($i['counts_for_insurance'] ?? false), 'show_on_payslip' => (bool) ($i['show_on_payslip'] ?? true),
            'component_id' => isset($i['component_id']) ? (int) $i['component_id'] : null,
            'manual_amount' => isset($i['manual_amount']) && $i['manual_amount'] !== null ? (int) $i['manual_amount'] : null,
            'is_kpi_base' => (bool) ($i['is_kpi_base'] ?? false), 'note' => $i['note'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $item đã chuẩn hoá
     * @param array<string, mixed> $c ngữ cảnh công
     * @return array<string, mixed>
     */
    private function computeItem(array $item, array $c, PayrollInput $in): array
    {
        /** @var Fraction $P */
        $P = $c['P'];
        $unit = $c['unit'];
        $amount = Fraction::of($item['amount']);
        if ($item['is_kpi_base']) {
            $amount = $amount->mul(Fraction::parse($in->kpiPct)->div(100));
        }

        $value = match ($item['calc_type']) {
            'fixed_monthly' => $item['prorate_partial_month'] ? $amount->mul($c['E']) : $amount,
            'per_workday' => $amount->mul($item['day_basis'] === 'paid' ? $P : $c['W']->add($c['HW'])),
            'prorated' => $amount->mul($P)->div($c['S']),
            'full_if_threshold' => $P->mul(100)->compare(Fraction::parse($item['attendance_threshold_pct'] ?? '100')->mul($c['S'])) >= 0 ? $amount : Fraction::zero(),
            'pct_insured_salary' => Fraction::of($c['insured'])->mul(Fraction::parse($item['rate'] ?? '0')->div(100)),
            'manual_monthly' => $amount,
            default => throw new DomainException('Kiểu tính khoản lương không hợp lệ: '.$item['calc_type']),
        };
        $auto = $value->roundTo($unit);
        $final = $item['manual_amount'] ?? $auto;

        $taxable = 0;
        $exempt = 0;
        if (in_array($item['group'], ['kpi', 'bonus'], true)) {
            $taxable = $final;
        } elseif ($item['group'] === 'allowance') {
            if ($item['is_taxable']) {
                $taxable = $final;
            } elseif ($item['tax_exempt_cap'] === null) {
                $exempt = $final;
            } else {
                $exempt = min($final, $item['tax_exempt_cap']);
                $taxable = $final - $exempt;
            }
        }

        return array_merge($item, ['config_amount' => $item['amount'], 'auto_amount' => $auto, 'amount' => $final, 'taxable_amount' => $taxable,
            'exempt_amount' => $exempt, 'is_manual' => $item['manual_amount'] !== null]);
    }
}
