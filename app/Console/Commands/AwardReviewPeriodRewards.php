<?php

namespace App\Console\Commands;

use App\Services\Reviews\ReviewPeriodRewardService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Thưởng cuối kỳ theo % review tốt. Mặc định xét kỳ liền trước (hôm qua thuộc kỳ nào thì xét kỳ đó):
 * chạy sáng Thứ 2 → tuần trước; chạy ngày 1 → tháng trước. Chạy lại an toàn (mỗi NV mỗi kỳ chỉ thưởng một lần).
 */
class AwardReviewPeriodRewards extends Command
{
    protected $signature = 'reviews:award-period {--period=week : week|month} {--date= : Ngày bất kỳ thuộc kỳ cần thưởng (Y-m-d), mặc định hôm qua}';

    protected $description = 'Thưởng điểm cuối tuần/tháng cho nhân viên có tỷ lệ đánh giá khách tốt đạt ngưỡng';

    public function handle(ReviewPeriodRewardService $service): int
    {
        $type = (string) $this->option('period');
        if (! in_array($type, ['week', 'month'], true)) {
            $this->error('--period phải là week hoặc month.');

            return self::INVALID;
        }

        $tz = config('app.timezone') ?: 'Asia/Ho_Chi_Minh';
        try {
            $date = $this->option('date')
                ? Carbon::createFromFormat('Y-m-d', (string) $this->option('date'), $tz)->startOfDay()
                : now($tz)->subDay()->startOfDay();
        } catch (\Throwable) {
            $this->error('--date phải có dạng Y-m-d.');

            return self::INVALID;
        }

        $r = $service->run($type, $date);
        if ($r['reason'] !== null) {
            $this->warn('Bỏ qua: ' . $r['reason']);

            return self::SUCCESS;
        }

        $this->info("Đã xét {$r['evaluated']} nhân viên, thưởng {$r['awarded']}, bỏ qua {$r['skipped']} (đã thưởng/không đủ điều kiện), lỗi {$r['failed']}.");

        return $r['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
