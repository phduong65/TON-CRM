<?php

namespace Tests\Unit;

use App\Models\Asset;
use App\Services\Hr\Assets\AssetValuationService;
use Carbon\Carbon;
use Tests\TestCase;

/** Thuần tính toán: dùng model chưa lưu, không cần DB. */
class AssetValuationServiceTest extends TestCase
{
    private AssetValuationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AssetValuationService;
    }

    private function asset(array $o = []): Asset
    {
        return (new Asset)->forceFill($o + ['original_value' => 12000000, 'purchase_date' => '2026-01-15', 'useful_life_months' => 12, 'status' => 'in_use']);
    }

    public function test_straight_line_depreciation_by_whole_months(): void
    {
        $this->assertSame(9000000.0, $this->service->residual($this->asset(), Carbon::parse('2026-04-15')));
        $this->assertSame(6000000.0, $this->service->residual($this->asset(), Carbon::parse('2026-07-15')));
    }

    public function test_month_boundary_counts_only_full_months(): void
    {
        $a = $this->asset();

        $this->assertSame(12000000.0, $this->service->residual($a, Carbon::parse('2026-02-14')));  // chưa đủ 1 tháng
        $this->assertSame(11000000.0, $this->service->residual($a, Carbon::parse('2026-02-15')));  // đúng 1 tháng
        $this->assertSame(11000000.0, $this->service->residual($a, Carbon::parse('2026-03-14')));  // 1 tháng 27 ngày vẫn là 1
    }

    public function test_last_day_of_month_counts_as_full_month(): void
    {
        $a = $this->asset(['purchase_date' => '2026-01-31']);

        $this->assertSame(11000000.0, $this->service->residual($a, Carbon::parse('2026-02-28')));
    }

    public function test_never_goes_below_zero_after_useful_life(): void
    {
        $this->assertSame(0.0, $this->service->residual($this->asset(), Carbon::parse('2027-01-15')));
        $this->assertSame(0.0, $this->service->residual($this->asset(), Carbon::parse('2030-06-01')));
    }

    public function test_without_useful_life_or_purchase_date_value_stays_original(): void
    {
        $now = Carbon::parse('2026-11-18');

        $this->assertSame(12000000.0, $this->service->residual($this->asset(['useful_life_months' => null]), $now));
        $this->assertSame(12000000.0, $this->service->residual($this->asset(['useful_life_months' => 0]), $now));
        $this->assertSame(12000000.0, $this->service->residual($this->asset(['purchase_date' => null]), $now));
    }

    public function test_as_of_before_purchase_date_keeps_original_value(): void
    {
        $this->assertSame(12000000.0, $this->service->residual($this->asset(), Carbon::parse('2025-12-01')));
    }

    public function test_disposed_asset_is_valued_at_disposal_date(): void
    {
        $a = $this->asset(['status' => 'disposed', 'disposed_on' => '2026-07-15']);

        $this->assertSame(6000000.0, $this->service->residual($a, Carbon::parse('2030-01-01')));
    }

    public function test_result_is_rounded_to_whole_dong(): void
    {
        $a = $this->asset(['original_value' => 10000000, 'useful_life_months' => 36, 'purchase_date' => '2026-01-01']);

        $this->assertSame(9722222.0, $this->service->residual($a, Carbon::parse('2026-02-01')));
    }

    public function test_totals_skip_disposed_and_residuals_are_keyed_by_id(): void
    {
        $live = $this->asset(['id' => 1]);
        $gone = $this->asset(['id' => 2, 'status' => 'disposed', 'disposed_on' => '2026-07-15']);
        $now = Carbon::parse('2026-07-15');

        $this->assertSame(['original' => 12000000.0, 'residual' => 6000000.0], $this->service->totals([$live, $gone], $now));
        $this->assertSame([1 => 6000000.0, 2 => 6000000.0], $this->service->residuals([$live, $gone], $now));
    }
}
