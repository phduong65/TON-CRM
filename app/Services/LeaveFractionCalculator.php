<?php

namespace App\Services;

use App\Models\Shift;
use App\Models\ShiftSchedule;
use Illuminate\Support\Collection;

/**
 * Quy đổi "ca được chọn nghỉ" sang tỉ lệ ngày, theo từng NGÀY làm việc:
 * - Nghỉ hết mọi ca của ngày đó (các ca được chọn + ca trùng giờ nghỉ kèm là toàn bộ ca còn lại
 *   trong ngày) → tính trọn 1 ngày, dù ca ngắn hơn công chuẩn.
 * - Nghỉ một phần (vẫn còn ca khác phải làm trong ngày) → theo công: giờ công thực của ca chia
 *   cho Shift::standardWorkHours() của chính ca đó (cùng cơ sở với AttendanceLog::computeCong()),
 *   không chia cho tổng các ca khác trong ngày; mỗi ngày tối đa 1.
 */
class LeaveFractionCalculator
{
    /** Ngưỡng coi 1 ngày là "nghỉ trọn ngày" (tránh sai số làm tròn 0.99). */
    public const FULL_DAY_THRESHOLD = 0.99;

    public function shiftFraction(?Shift $shift): float
    {
        if (!$shift || !$shift->start_time || !$shift->end_time) {
            return 0.0;
        }

        $netMinutes      = max(0, $shift->durationMinutes());
        $standardMinutes = $shift->standardWorkHours() * 60;

        return $standardMinutes > 0 ? round(min(1, $netMinutes / $standardMinutes), 2) : 0.0;
    }

    /**
     * @param  Collection<int, ShiftSchedule>  $selected       ca được chọn nghỉ (đã eager-load shift)
     * @param  Collection<int, ShiftSchedule>  $otherScheduled các ca CÒN `scheduled` của cùng nhân viên
     *                                                         trong những ngày đó, không nằm trong $selected
     * @return array{fractions: array<int, float>, siblings: Collection<int, ShiftSchedule>}
     *         fractions: scheduleId => tỉ lệ (gồm cả ca nghỉ kèm, tỉ lệ 0); siblings: ca trùng giờ nghỉ kèm
     */
    public function resolve(Collection $selected, Collection $otherScheduled): array
    {
        $fractions = [];
        $siblings  = collect();

        $selected
            ->groupBy(fn(ShiftSchedule $s) => $s->work_date->toDateString())
            ->each(function (Collection $onDate, string $date) use ($otherScheduled, &$fractions, &$siblings) {
                $others = $otherScheduled->filter(fn(ShiftSchedule $o) => $o->work_date->toDateString() === $date);

                // Ca trùng giờ với ca đã chọn là ca thay thế của cùng 1 ngày làm việc → nghỉ kèm.
                $daySiblings = $others->filter(
                    fn(ShiftSchedule $o) => $onDate->contains(fn(ShiftSchedule $s) => $this->overlaps($s->effectiveShift(), $o->effectiveShift()))
                );
                $isWholeDay = $others->count() === $daySiblings->count();

                $dayFractions = $this->capPerDay($onDate);
                if ($isWholeDay) {
                    $dayFractions = $this->scaleToWholeDay($dayFractions);
                }

                $fractions += $dayFractions;
                foreach ($daySiblings as $sibling) {
                    $fractions[$sibling->id] = 0.0;
                    $siblings->push($sibling);
                }
            });

        return ['fractions' => $fractions, 'siblings' => $siblings->values()];
    }

    /**
     * Tỉ lệ theo công của từng ca, cộng dồn tối đa 1 trong ngày (chọn cả 2 ca chồng giờ vẫn chỉ là
     * 1 ngày — ca xếp sau nhận phần còn lại, có thể là 0).
     *
     * @param  Collection<int, ShiftSchedule>  $onDate  các ca được chọn của 1 ngày
     * @return array<int, float>
     */
    private function capPerDay(Collection $onDate): array
    {
        $result    = [];
        $remaining = 1.0;

        foreach ($onDate->sortBy(fn(ShiftSchedule $s) => $s->effectiveShift()?->start_time ?? '') as $schedule) {
            $fraction = min($this->shiftFraction($schedule->effectiveShift()), $remaining);
            $remaining = round($remaining - $fraction, 2);
            $result[$schedule->id] = round($fraction, 2);
        }

        return $result;
    }

    /**
     * Nghỉ hết ngày nhưng tổng theo công < 1 (ca ngắn hơn công chuẩn): nâng tổng lên đúng 1, giữ tỉ lệ
     * giữa các ca; ca cuối nhận phần dư để tổng không lệch do làm tròn.
     *
     * @param  array<int, float>  $fractions
     * @return array<int, float>
     */
    private function scaleToWholeDay(array $fractions): array
    {
        $sum = array_sum($fractions);
        if ($sum <= 0 || $sum >= 1) {
            return $fractions;
        }

        $ids    = array_keys($fractions);
        $lastId = end($ids);
        $scaled = [];
        $used   = 0.0;

        foreach ($fractions as $id => $fraction) {
            if ($id === $lastId) {
                $scaled[$id] = round(1 - $used, 2);
                continue;
            }
            $scaled[$id] = round($fraction / $sum, 2);
            $used += $scaled[$id];
        }

        return $scaled;
    }

    private function overlaps(?Shift $a, ?Shift $b): bool
    {
        $wa = $this->window($a);
        $wb = $this->window($b);

        return $wa && $wb && $wa[0] < $wb[1] && $wb[0] < $wa[1];
    }

    /** @return array{0:int,1:int}|null  [phút bắt đầu, phút kết thúc] tính từ 00:00, ca qua đêm cộng 24h. */
    private function window(?Shift $shift): ?array
    {
        if (!$shift || !$shift->start_time || !$shift->end_time) {
            return null;
        }

        $start = $this->minutes($shift->start_time);
        $end   = $this->minutes($shift->end_time);
        if ($end <= $start) {
            $end += 24 * 60;
        }

        return [$start, $end];
    }

    private function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($time, 0, 5)));

        return $h * 60 + $m;
    }
}
