<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Khoản lương (phụ cấp, KPI, thưởng, khấu trừ). branch_id null = áp dụng mọi chi nhánh. */
class PayrollComponent extends Model
{
    use SoftDeletes;

    public const GROUPS = ['allowance' => 'Phụ cấp', 'kpi' => 'KPI', 'bonus' => 'Thưởng', 'deduction' => 'Khấu trừ sau thuế'];

    public const CALC_TYPES = [
        'fixed_monthly' => 'Cố định theo tháng',
        'per_workday' => 'Theo ngày công',
        'prorated' => 'Theo tỷ lệ ngày công',
        'full_if_threshold' => 'Đủ nếu đạt ngưỡng chuyên cần',
        'pct_insured_salary' => 'Phần trăm lương đóng bảo hiểm',
        'manual_monthly' => 'Nhập tay hằng tháng',
    ];

    public const DAY_BASES = ['worked' => 'Ngày đi làm thực tế', 'paid' => 'Ngày hưởng lương'];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saving(function (self $model) {
            $model->branch_key = (int) ($model->branch_id ?? 0);
        });
    }

    protected function casts(): array
    {
        return [
            'branch_key' => 'integer', 'default_amount' => 'decimal:2', 'rate' => 'decimal:4', 'attendance_threshold_pct' => 'decimal:2', 'tax_exempt_cap' => 'decimal:2',
            'prorate_partial_month' => 'boolean', 'is_taxable' => 'boolean', 'counts_for_insurance' => 'boolean', 'show_on_payslip' => 'boolean',
            'is_active' => 'boolean', 'contract_aliases' => 'array',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }
}
