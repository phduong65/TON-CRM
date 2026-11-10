<?php

namespace App\Console\Commands;

use App\Models\MonthlyEmployeeScore;
use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ResetAllScores extends Command
{
    protected $signature = 'scores:reset-all
                            {--force : Bỏ qua bước xác nhận}';

    protected $description = 'Reset toàn bộ điểm của mọi nhân viên ở mọi tháng về điểm mặc định (giữ nguyên lịch sử phiếu phạt/thưởng)';

    public function handle(): int
    {
        $total = MonthlyEmployeeScore::count();

        if ($total === 0) {
            $this->info('Không có bản ghi điểm nào để reset.');
            return self::SUCCESS;
        }

        $initialScore = (int) Setting::getValue('default_score_per_month', 100);
        $zone         = MonthlyEmployeeScore::computeZone($initialScore);

        $this->warn("Sẽ reset {$total} bản ghi điểm (tất cả tháng, tất cả nhân viên) về {$initialScore} điểm.");
        $this->warn('Thao tác này KHÔNG thể hoàn tác.');

        if (!$this->option('force') && !$this->confirm('Bạn chắc chắn muốn tiếp tục?')) {
            $this->info('Đã huỷ.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($initialScore, $zone) {
            MonthlyEmployeeScore::query()->update([
                'initial_score'   => $initialScore,
                'deducted_points' => 0,
                'rewarded_points' => 0,
                'surplus_points'  => 0,
                'final_score'     => $initialScore,
                'zone'            => $zone,
            ]);
        });

        activity()
            ->withProperties(['records' => $total, 'initial_score' => $initialScore])
            ->log('reset_all_scores');

        $this->info("Hoàn tất. Đã reset {$total} bản ghi về {$initialScore} điểm.");

        return self::SUCCESS;
    }
}
