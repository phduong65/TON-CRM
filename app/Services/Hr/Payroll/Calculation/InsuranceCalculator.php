<?php

namespace App\Services\Hr\Payroll\Calculation;

use App\Services\Hr\Payroll\Money;
use DomainException;

/**
 * Bảo hiểm bắt buộc và kinh phí công đoàn. Thuần (không truy cập DB); mọi tỷ lệ, trần, ngưỡng lấy từ ParamBag.
 * Mỗi quỹ làm tròn riêng một lần theo đơn vị làm tròn; tổng là cộng các quỹ đã làm tròn.
 */
final class InsuranceCalculator
{
    /** Quỹ tính trên căn cứ BHTN (còn lại dùng căn cứ BHXH, BHYT). */
    private const UNEMPLOYMENT = 'unemployment';

    /**
     * @return array{employee: int, employer: int, union_fund: int, skip_reason: ?string, breakdown: array<string, mixed>}
     */
    public function calculate(ParamBag $p, bool $isInsured, int $insuredSalary, ?string $region, Fraction $unpaidLeaveDays, int $unit): array
    {
        $empty = ['employee' => 0, 'employer' => 0, 'union_fund' => 0, 'skip_reason' => null, 'breakdown' => []];
        if (! $isInsured) {
            return ['skip_reason' => 'not_insured'] + $empty;
        }

        // Căn cứ BHXH, BHYT áp trần; kinh phí công đoàn tính trên cùng căn cứ đã áp trần.
        $socialBase = min($insuredSalary, $p->money('insurance.reference_salary') * $p->int('insurance.cap_multiplier'));
        $union = $this->union($p, $socialBase, $unit);
        $skipDays = $p->int('insurance.unpaid_leave_skip_days');
        // Ngưỡng 0 nghĩa là không áp dụng quy tắc bỏ qua theo nghỉ không lương.
        if ($skipDays > 0 && $unpaidLeaveDays->compare(Fraction::of($skipDays)) >= 0) {
            return ['skip_reason' => 'unpaid_leave', 'union_fund' => $union] + $empty;
        }

        if ($region === null || $region === '') {
            throw new DomainException('Chi nhánh chưa chọn vùng lương nên chưa tính được bảo hiểm thất nghiệp.');
        }
        $minimumWage = Money::fromDecimal((string) $p->mapItem('region.minimum_wage', $region));
        $unemploymentBase = min($insuredSalary, $minimumWage * $p->int('insurance.bhtn_cap_multiplier'));

        $employee = $this->funds($p, 'insurance.employee_rates', $socialBase, $unemploymentBase, $unit);
        $employer = $this->funds($p, 'insurance.employer_rates', $socialBase, $unemploymentBase, $unit);

        return [
            'employee' => array_sum($employee), 'employer' => array_sum($employer), 'union_fund' => $union, 'skip_reason' => null,
            'breakdown' => ['social_base' => $socialBase, 'unemployment_base' => $unemploymentBase, 'employee' => $employee, 'employer' => $employer, 'union_fund' => $union],
        ];
    }

    private function union(ParamBag $p, int $base, int $unit): int
    {
        return Fraction::of($base)->mul($p->rate('insurance.union_fund_rate'))->roundTo($unit);
    }

    /** @return array<string, int> */
    private function funds(ParamBag $p, string $key, int $socialBase, int $unemploymentBase, int $unit): array
    {
        $rates = $p->get($key);
        $out = [];
        foreach ((array) $rates as $fund => $pct) {
            $base = $fund === self::UNEMPLOYMENT ? $unemploymentBase : $socialBase;
            $out[$fund] = Fraction::of($base)->mul(Fraction::parse((string) $pct)->div(100))->roundTo($unit);
        }

        return $out;
    }
}
