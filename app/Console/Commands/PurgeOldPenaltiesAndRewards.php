<?php

namespace App\Console\Commands;

use App\Models\EmployeeScore;
use App\Models\Penalty;
use App\Models\Reward;
use App\Services\AttachmentService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Xoá VĨNH VIỄN toàn bộ phiếu phạt & phiếu thưởng tạo trước một ngày (mặc định 01/11/2026), kèm
 * lịch sử điểm (employee_scores) trỏ tới các phiếu đó và file đính kèm của phiếu phạt.
 * Không đụng tới bảng điểm tháng (monthly_employee_scores).
 *
 * Xem trước:  php artisan records:purge-before --dry-run
 * Thực hiện:  php artisan records:purge-before
 */
class PurgeOldPenaltiesAndRewards extends Command
{
    protected $signature = 'records:purge-before
                            {date=2026-11-01 : Xoá phiếu tạo TRƯỚC ngày này (Y-m-d, theo múi giờ ứng dụng)}
                            {--dry-run : Chỉ đếm, không xoá}
                            {--force : Bỏ qua bước xác nhận}';

    protected $description = 'Xoá vĩnh viễn tất cả phiếu phạt và phiếu thưởng trước một ngày (mặc định 01/11/2026)';

    public function handle(AttachmentService $attachments): int
    {
        try {
            $cutoff = Carbon::createFromFormat('Y-m-d', $this->argument('date'))->startOfDay();
        } catch (\Throwable $e) {
            $this->error('Ngày không hợp lệ, dùng định dạng Y-m-d (VD 2026-11-01).');
            return self::FAILURE;
        }

        $penaltyIds = Penalty::where('created_at', '<', $cutoff)->pluck('id');
        $rewardIds  = Reward::withTrashed()->where('created_at', '<', $cutoff)->pluck('id');
        $scoreCount = EmployeeScore::where(function ($q) use ($penaltyIds, $rewardIds) {
            $q->where(fn($qq) => $qq->where('reference_type', Penalty::class)->whereIn('reference_id', $penaltyIds))
              ->orWhere(fn($qq) => $qq->where('reference_type', Reward::class)->whereIn('reference_id', $rewardIds));
        })->count();

        $this->table(['Đối tượng', 'Số lượng'], [
            ['Phiếu phạt trước ' . $cutoff->format('d/m/Y'), $penaltyIds->count()],
            ['Phiếu thưởng trước ' . $cutoff->format('d/m/Y'), $rewardIds->count()],
            ['Dòng lịch sử điểm liên quan', $scoreCount],
        ]);

        if ($this->option('dry-run')) {
            $this->info('Dry-run: chưa xoá gì.');
            return self::SUCCESS;
        }
        if ($penaltyIds->isEmpty() && $rewardIds->isEmpty()) {
            $this->info('Không có gì để xoá.');
            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm('Xoá VĨNH VIỄN các bản ghi trên? Không thể hoàn tác (nên backup DB trước).')) {
            $this->warn('Đã huỷ.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($penaltyIds, $rewardIds) {
            foreach ($penaltyIds->chunk(500) as $chunk) {
                EmployeeScore::where('reference_type', Penalty::class)->whereIn('reference_id', $chunk)->delete();
                Penalty::whereIn('id', $chunk)->delete(); // cascade: members, attachments, appeals...
            }
            foreach ($rewardIds->chunk(500) as $chunk) {
                EmployeeScore::where('reference_type', Reward::class)->whereIn('reference_id', $chunk)->delete();
                Reward::withTrashed()->whereIn('id', $chunk)->forceDelete();
            }
        });

        // File đính kèm xoá sau khi DB đã commit
        foreach ($penaltyIds as $id) {
            $attachments->deleteForPenalty($id);
        }

        $this->info("Đã xoá {$penaltyIds->count()} phiếu phạt, {$rewardIds->count()} phiếu thưởng, {$scoreCount} dòng lịch sử điểm.");
        return self::SUCCESS;
    }
}
