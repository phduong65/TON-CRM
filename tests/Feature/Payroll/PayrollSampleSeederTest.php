<?php

namespace Tests\Feature\Payroll;

use App\Models\Branch;
use App\Models\PayrollPeriod;
use Database\Seeders\HrDotASampleSeeder;
use Database\Seeders\HrDotCSampleSeeder;

class PayrollSampleSeederTest extends PayrollTestCase
{
    public function test_seeder_builds_previous_period_through_services_and_is_idempotent(): void
    {
        $this->seed(HrDotASampleSeeder::class);
        $this->seed(HrDotCSampleSeeder::class);

        $branch = Branch::where('code', 'DSE')->firstOrFail();
        $period = PayrollPeriod::where('branch_id', $branch->id)->first();
        $this->assertNotNull($period, 'Phải có kỳ lương mẫu của tháng trước');
        $this->assertSame('2026-11-01', $period->period_start->toDateString());
        $this->assertNotNull($period->calculated_at);
        // Nhân viên mẫu có thể chưa có chấm công (thực lĩnh âm) nên kỳ có thể còn mở; tham số mẫu chưa xác nhận nên không bao giờ tới "đã duyệt".
        $this->assertContains($period->status, ['open', 'locked']);
        $this->assertTrue($period->uses_unverified_parameters || $period->isOpen());
        $this->assertGreaterThan(0, $period->lines()->count());

        $lines = $period->lines()->count();
        $this->seed(HrDotCSampleSeeder::class);
        $this->assertSame(1, PayrollPeriod::where('branch_id', $branch->id)->count());
        $this->assertSame($lines, $period->lines()->count());
    }

    public function test_seeder_adds_insurance_sample_data_idempotently_or_skips_when_period_is_open(): void
    {
        $this->seed(HrDotASampleSeeder::class);
        $this->seed(HrDotCSampleSeeder::class);

        $branch = Branch::where('code', 'DSE')->firstOrFail();
        $this->assertSame(1, \App\Models\InsuranceUnitSetting::where('branch_id', $branch->id)->count());
        $period = PayrollPeriod::where('branch_id', $branch->id)->firstOrFail();
        if ($period->isFrozen()) {
            $this->assertSame($period->lines()->count(), \App\Models\InsuranceMonthlyLine::where('period_id', $period->id)->count());
            $record = \App\Models\InsuranceC12Record::where('branch_id', $branch->id)->first();
            $this->assertNotNull($record);
            $this->assertContains($record->match_status, ['mismatched', 'unchecked'], 'C12 mẫu cố ý lệch số lao động');
        } else {
            $this->assertSame(0, \App\Models\InsuranceMonthlyLine::count(), 'Kỳ còn mở: bỏ qua dòng bảo hiểm mẫu');
        }

        $counts = [\App\Models\InsuranceMonthlyLine::count(), \App\Models\InsuranceC12Record::count(), \App\Models\InsuranceChangeReport::count(), \App\Models\InsuranceUnitSetting::count()];
        $this->seed(HrDotCSampleSeeder::class);
        $this->assertSame($counts, [\App\Models\InsuranceMonthlyLine::count(), \App\Models\InsuranceC12Record::count(), \App\Models\InsuranceChangeReport::count(), \App\Models\InsuranceUnitSetting::count()]);
    }
}
