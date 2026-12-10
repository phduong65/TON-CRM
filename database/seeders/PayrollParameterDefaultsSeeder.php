<?php

namespace Database\Seeders;

use App\Models\PayrollParameter;
use Illuminate\Database\Seeder;

/**
 * CHỈ DÙNG CHO MÔI TRƯỜNG DEV (gọi từ DatabaseSeeder, không gọi từ migration).
 * Mọi giá trị là số MINH HOẠ, chưa được xác nhận (verified_at = null); kế toán/pháp chế phải
 * nhập lại theo văn bản hiện hành rồi xác nhận trước khi dùng cho kỳ lương thật.
 */
class PayrollParameterDefaultsSeeder extends Seeder
{
    public const BASIS = 'Giá trị minh hoạ — CẦN kế toán/pháp chế xác nhận trước khi dùng';

    public const EFFECTIVE_FROM = '2026-01-01';

    /** @return array<string, mixed> */
    public static function samples(): array
    {
        return [
            'region.minimum_wage' => ['I' => 4960000, 'II' => 4410000, 'III' => 3860000, 'IV' => 3450000],
            'region.minimum_hourly' => ['I' => 23800, 'II' => 21200, 'III' => 18600, 'IV' => 16600],
            'insurance.reference_salary' => 2340000,
            'insurance.cap_multiplier' => 20,
            'insurance.bhtn_cap_multiplier' => 20,
            'insurance.employee_rates' => ['retirement' => '8', 'health' => '1.5', 'unemployment' => '1'],
            'insurance.employer_rates' => ['sickness_maternity' => '3', 'retirement' => '14', 'occupational' => '0.5', 'health' => '3', 'unemployment' => '1'],
            'insurance.union_fund_rate' => '2',
            'insurance.unpaid_leave_skip_days' => 14,
            'insurance.exempt_contract_types' => ['collaborator'],
            'insurance.part_time_min_salary' => 0,
            'insurance.c12_tolerance' => 1000,
            'pit.personal_deduction' => 11000000,
            'pit.dependent_deduction' => 4400000,
            'pit.brackets' => [
                ['to' => 5000000, 'rate' => '5'], ['to' => 10000000, 'rate' => '10'], ['to' => 18000000, 'rate' => '15'],
                ['to' => 32000000, 'rate' => '20'], ['to' => 52000000, 'rate' => '25'], ['to' => 80000000, 'rate' => '30'], ['to' => null, 'rate' => '35'],
            ],
            'pit.flat_rate' => '10',
            'pit.flat_threshold' => 2000000,
            'pit.flat_contract_types' => ['collaborator'],
            'pit.exempt_ot_premium' => true,
            'ot.rate_normal' => '150',
            'ot.rate_rest' => '200',
            'ot.rate_holiday' => '300',
            'night.premium_rate' => '30',
            'night.window' => ['from' => '22:00', 'to' => '06:00'],
            'payroll.rounding_unit' => 1,
            'probation.min_salary_pct' => '85',
        ];
    }

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('PayrollParameterDefaultsSeeder chỉ chạy ở local/testing: số minh hoạ chưa được kế toán xác nhận.');

            return;
        }

        foreach (self::samples() as $key => $value) {
            // Không ghi đè phiên bản đã có (kể cả đã được người dùng sửa hoặc xác nhận).
            if (PayrollParameter::query()->where('key', $key)->where('branch_key', 0)->exists()) {
                continue;
            }
            PayrollParameter::create([
                'branch_id' => null, 'key' => $key, 'value' => $value, 'effective_from' => self::EFFECTIVE_FROM,
                'legal_basis' => self::BASIS, 'note' => null, 'verified_at' => null, 'verified_by' => null, 'created_by' => null,
            ]);
        }
    }
}
