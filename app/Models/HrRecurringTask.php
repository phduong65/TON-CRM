<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class HrRecurringTask extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['shift_weekend' => 'boolean', 'is_active' => 'boolean', 'day_of_month' => 'integer', 'remind_before_days' => 'integer'];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** Ngày đến hạn "thô" của tháng chứa $month (chưa dời cuối tuần). */
    public function rawDueFor(CarbonImmutable $month): CarbonImmutable
    {
        $start = $month->startOfMonth();

        return $start->setDay(min($this->day_of_month, $start->daysInMonth));
    }

    /** Hạn của tháng chứa $month: day_of_month bị chặn bởi số ngày của tháng; Thứ 7/CN dời sang Thứ Hai nếu bật. */
    public function dueDateFor(CarbonImmutable $month): CarbonImmutable
    {
        $due = $this->rawDueFor($month);
        if ($this->shift_weekend) {
            if ($due->isSaturday()) {
                $due = $due->addDays(2);
            } elseif ($due->isSunday()) {
                $due = $due->addDay();
            }
        }

        return $due;
    }

    /** Task key của kỳ (tháng) chứa $month. */
    public function periodKey(CarbonImmutable $month): string
    {
        return "recurring:{$this->id}:{$month->format('Y-m')}";
    }

    /**
     * Lần đến hạn TIẾP THEO: kỳ hiện tại nếu chưa có resolution, ngược lại chuyển sang kỳ kế.
     * Kỳ hiện tại chưa xong và đã quá hạn vẫn được trả về (quá hạn).
     *
     * @param  array<int, string>  $resolvedKeys  các task_key đã xử lý
     * @return array{key: string, due: CarbonImmutable, month: CarbonImmutable}
     */
    public function nextOccurrence(CarbonImmutable $today, array $resolvedKeys): array
    {
        $month = $today->startOfMonth();
        for ($i = 0; $i < 3; $i++) {
            if (! in_array($this->periodKey($month), $resolvedKeys, true)) {
                break;
            }
            $month = $month->addMonthNoOverflow();
        }

        return ['key' => $this->periodKey($month), 'due' => $this->dueDateFor($month), 'month' => $month];
    }

    /** Chú thích khi hạn bị dời do rơi vào cuối tuần, ngược lại null. */
    public function shiftNote(CarbonImmutable $month): ?string
    {
        $raw = $this->rawDueFor($month);
        $due = $this->dueDateFor($month);
        if ($raw->equalTo($due)) {
            return null;
        }

        return 'ngày '.$raw->format('d/m').' là '.($raw->isSaturday() ? 'Thứ Bảy' : 'Chủ nhật').' → chuyển sang Thứ Hai '.$due->format('d/m');
    }
}
