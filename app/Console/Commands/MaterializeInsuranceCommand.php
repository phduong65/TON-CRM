<?php

namespace App\Console\Commands;

use App\Models\PayrollPeriod;
use App\Services\Hr\Insurance\InsuranceListService;
use Illuminate\Console\Command;

/** Dựng lại danh sách đóng BHXH cho kỳ lương đã chốt (kể cả kỳ chốt trước khi có M7). Chạy lại không tạo dòng trùng. */
class MaterializeInsuranceCommand extends Command
{
    protected $signature = 'insurance:materialize {period? : id kỳ lương; bỏ trống = mọi kỳ đã chốt}';

    protected $description = 'Dựng lại danh sách đóng BHXH từ bảng lương đã chốt';

    public function handle(InsuranceListService $service): int
    {
        $periods = PayrollPeriod::query()->whereIn('status', PayrollPeriod::FROZEN_STATUSES)
            ->when($this->argument('period'), fn ($q, $id) => $q->whereKey((int) $id))->orderBy('period_start')->orderBy('id')->get();
        foreach ($periods as $period) {
            $count = $service->materialize($period);
            $this->line("Kỳ #{$period->id} ({$period->periodLabel()}): {$count} dòng");
        }
        // Kỳ đã mở lại mà dòng cũ còn sót (listener mở lại bị lỗi): dọn qua forget().
        $stale = PayrollPeriod::query()->where('status', 'open')->whereHas('insuranceLines')
            ->when($this->argument('period'), fn ($q, $id) => $q->whereKey((int) $id))->get();
        foreach ($stale as $period) {
            $service->forget($period);
            $this->line("Kỳ #{$period->id} ({$period->periodLabel()}) đang mở: đã dọn danh sách cũ");
        }
        $this->info($periods->count().' kỳ đã dựng, '.$stale->count().' kỳ đã dọn.');

        return self::SUCCESS;
    }
}
