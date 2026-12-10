<?php

namespace App\Services\Hr\Payroll\Calculation;

/** Thuế thu nhập cá nhân. Thuần (không truy cập DB); biểu thuế, giảm trừ, thuế suất lấy từ ParamBag. */
final class PitCalculator
{
    /** Giảm trừ gia cảnh (chỉ cách luỹ tiến). */
    public function familyDeduction(ParamBag $p, int $dependents): int
    {
        return $p->money('pit.personal_deduction') + max(0, $dependents) * $p->money('pit.dependent_deduction');
    }

    /** Luỹ tiến từng phần: cộng các phần chính xác rồi làm tròn MỘT lần. */
    public function progressive(ParamBag $p, int $assessable, int $unit): int
    {
        if ($assessable <= 0) {
            return 0;
        }
        $sum = Fraction::zero();
        $previous = 0;
        foreach ((array) $p->get('pit.brackets') as $bracket) {
            $upper = isset($bracket['to']) && $bracket['to'] !== null ? (int) $bracket['to'] : null;
            $top = $upper === null ? $assessable : min($assessable, $upper);
            if ($top > $previous) {
                $sum = $sum->add(Fraction::of($top - $previous)->mul(Fraction::parse((string) $bracket['rate'])->div(100)));
            }
            if ($upper === null || $assessable <= $upper) {
                break;
            }
            $previous = $upper;
        }

        return $sum->roundTo($unit);
    }

    /** Khấu trừ một lần: từ ngưỡng chi trả trở lên khấu trừ toàn bộ; có cam kết thì không khấu trừ. */
    public function flat(ParamBag $p, int $taxableIncome, bool $hasCommitment, int $unit): int
    {
        if ($hasCommitment) {
            return 0;
        }
        if ($taxableIncome < $p->money('pit.flat_threshold')) {
            return 0;
        }

        return Fraction::of($taxableIncome)->mul($p->rate('pit.flat_rate'))->roundTo($unit);
    }
}
