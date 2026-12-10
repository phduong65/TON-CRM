<?php

namespace Database\Seeders;

use App\Models\PayrollComponent;
use Illuminate\Database\Seeder;

/**
 * Danh mục khoản lương toàn hệ thống (khớp EmployeeContract::DEFAULT_ALLOWANCES).
 * Idempotent theo code. KHÔNG đặt số tiền hay mức miễn thuế: trần miễn thuế để trống chờ kế toán nhập.
 */
class PayrollComponentSeeder extends Seeder
{
    public function run(): void
    {
        // [code, name, group, calc_type, day_basis, taxable, insured, aliases, extra]
        $rows = [
            ['position_allowance', 'Phụ cấp chức vụ', 'allowance', 'fixed_monthly', 'worked', true, true, ['Phụ cấp chức vụ'], ['prorate_partial_month' => false]],
            ['meal', 'Ăn ca', 'allowance', 'per_workday', 'worked', false, false, ['Ăn ca'], []],
            ['phone', 'Điện thoại', 'allowance', 'fixed_monthly', 'worked', false, false, ['Điện thoại'], []],
            ['uniform', 'Trang phục', 'allowance', 'fixed_monthly', 'worked', false, false, ['Trang phục'], []],
            ['transport', 'Xăng xe, đi lại', 'allowance', 'fixed_monthly', 'worked', false, false, ['Xăng xe, đi lại'], []],
            ['attendance_bonus', 'Chuyên cần', 'allowance', 'full_if_threshold', 'worked', true, false, ['Chuyên cần'], ['attendance_threshold_pct' => 100]],
            ['responsibility', 'Phụ cấp trách nhiệm', 'allowance', 'fixed_monthly', 'worked', true, true, [], ['prorate_partial_month' => false]],
            ['seniority', 'Phụ cấp thâm niên', 'allowance', 'fixed_monthly', 'worked', true, true, [], ['prorate_partial_month' => false]],
            ['hazard', 'Phụ cấp độc hại', 'allowance', 'fixed_monthly', 'worked', true, false, [], []],
            ['region', 'Phụ cấp khu vực', 'allowance', 'fixed_monthly', 'worked', true, false, [], []],
            ['housing', 'Phụ cấp nhà ở', 'allowance', 'fixed_monthly', 'worked', true, false, [], []],
            ['night_shift', 'Phụ cấp ca đêm', 'allowance', 'manual_monthly', 'worked', true, false, [], []],
            ['other_taxable', 'Khoản khác chịu thuế', 'allowance', 'manual_monthly', 'worked', true, false, [], []],

            ['kpi', 'Thưởng KPI', 'kpi', 'prorated', 'worked', true, false, [], []],

            ['holiday_bonus', 'Thưởng lễ, tết', 'bonus', 'manual_monthly', 'worked', true, false, [], []],
            ['other_bonus', 'Thưởng khác', 'bonus', 'manual_monthly', 'worked', true, false, [], []],

            ['advance', 'Tạm ứng', 'deduction', 'manual_monthly', 'worked', false, false, [], []],
            ['compensation', 'Bồi thường thiệt hại', 'deduction', 'manual_monthly', 'worked', false, false, [], []],
            ['union_fee', 'Đoàn phí công đoàn', 'deduction', 'pct_insured_salary', 'worked', false, false, [], []],
            ['other_deduction', 'Khoản trừ khác', 'deduction', 'manual_monthly', 'worked', false, false, [], []],
        ];

        foreach ($rows as $i => [$code, $name, $group, $calc, $basis, $taxable, $insured, $aliases, $extra]) {
            // Idempotent theo code và KHÔNG ghi đè khoản đã được người dùng chỉnh (kể cả đã xoá mềm).
            PayrollComponent::withTrashed()->firstOrCreate(['branch_key' => 0, 'code' => $code], [
                'branch_id' => null, 'name' => $name, 'group' => $group, 'calc_type' => $calc, 'day_basis' => $basis,
                'is_taxable' => $taxable, 'counts_for_insurance' => $insured, 'contract_aliases' => $aliases,
                'sort_order' => ($i + 1) * 10, 'is_active' => true,
            ] + $extra);
        }
    }
}
