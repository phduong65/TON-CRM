<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\PayrollPeriod;
use App\Models\PayrollStaffingSheet;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Kỳ lương minh họa, chỉ nạp thủ công vào cơ sở SQLite demo tách biệt. */
class HrDashboardPayrollDemoSeeder extends Seeder
{
    public function run(): void
    {
        $database = (string) config('database.connections.sqlite.database');
        if (! app()->environment('local', 'testing') || config('database.default') !== 'sqlite'
            || (! app()->environment('testing') && basename($database) !== 'hr-dashboard-demo.sqlite')) {
            throw new \RuntimeException('Chỉ tạo dữ liệu lương mẫu trong SQLite hr-dashboard-demo.sqlite hoặc môi trường test.');
        }

        DB::transaction(function (): void {
            $branch = Branch::firstOrCreate(['code' => 'HR-PAY-DEMO'], ['name' => 'Chi nhánh lương mẫu', 'is_active' => true]);
            foreach ([2 => 184500000, 1 => 197200000, 0 => 205600000] as $monthsAgo => $total) {
                $month = now()->startOfMonth()->subMonthsNoOverflow($monthsAgo);
                $sheet = PayrollStaffingSheet::firstOrCreate(['branch_id' => $branch->id, 'period_start' => $month->toDateString()], [
                    'status' => 'approved', 'source' => 'manual',
                ]);
                PayrollPeriod::firstOrCreate(['branch_id' => $branch->id, 'period_start' => $month->toDateString()], [
                    'period_end' => $month->copy()->endOfMonth()->toDateString(), 'staffing_sheet_id' => $sheet->id,
                    'status' => 'locked', 'totals' => [
                        'headcount' => 23, 'total_cost' => $total, 'base_pay' => (int) ($total * 0.7),
                        'allowance_total' => (int) ($total * 0.1), 'kpi' => (int) ($total * 0.1),
                        'insurance_employer' => (int) ($total * 0.1),
                    ],
                ]);
            }
        });
    }
}
