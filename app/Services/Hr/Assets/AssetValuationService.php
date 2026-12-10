<?php

namespace App\Services\Hr\Assets;

use App\Models\Asset;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Giá trị còn lại theo khấu hao đường thẳng, tính theo tháng tròn. Thuần tính toán, không query.
 */
class AssetValuationService
{
    /** Số tháng tròn từ $from đến $to (ngày cuối tháng được coi là đủ tháng). Không âm. */
    public function wholeMonths(CarbonInterface $from, CarbonInterface $to): int
    {
        $from = Carbon::parse($from->toDateString());
        $to = Carbon::parse($to->toDateString());
        if ($to->lessThanOrEqualTo($from)) {
            return 0;
        }
        $months = ($to->year - $from->year) * 12 + ($to->month - $from->month);
        if ($to->day < $from->day && ! $to->isLastOfMonth()) {
            $months--;
        }

        return max(0, $months);
    }

    /** Mốc tính: ngày thanh lý nếu đã thanh lý, ngược lại $asOf hoặc hôm nay. */
    public function asOf(Asset $asset, ?CarbonInterface $asOf = null): CarbonInterface
    {
        if ($asset->status === 'disposed') {
            return $asset->disposed_on ?? ($asOf ?? today());
        }

        return $asOf ?? today();
    }

    public function residual(Asset $asset, ?CarbonInterface $asOf = null): float
    {
        $original = (float) $asset->original_value;
        $life = (int) $asset->useful_life_months;
        if ($life <= 0 || ! $asset->purchase_date) {
            return $original;
        }
        $months = $this->wholeMonths($asset->purchase_date, $this->asOf($asset, $asOf));

        return round($original * max(0, 1 - $months / $life), 0);
    }

    /**
     * Giá trị còn lại của cả collection, tính 1 lần.
     *
     * @param  iterable<Asset>  $assets
     * @return array<int, float> asset id => giá trị còn lại
     */
    public function residuals(iterable $assets, ?CarbonInterface $asOf = null): array
    {
        $out = [];
        foreach ($assets as $asset) {
            $out[$asset->id] = $this->residual($asset, $asOf);
        }

        return $out;
    }

    /**
     * Tổng nguyên giá và giá trị còn lại; tài sản đã thanh lý không tính vào tổng.
     *
     * @param  iterable<Asset>  $assets
     * @return array{original: float, residual: float}
     */
    public function totals(iterable $assets, ?CarbonInterface $asOf = null): array
    {
        $original = 0.0;
        $residual = 0.0;
        foreach ($assets as $asset) {
            if ($asset->status === 'disposed') {
                continue;
            }
            $original += (float) $asset->original_value;
            $residual += $this->residual($asset, $asOf);
        }

        return ['original' => $original, 'residual' => $residual];
    }
}
