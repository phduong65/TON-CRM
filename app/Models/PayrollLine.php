<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Một dòng lương của nhân viên trong kỳ: mọi số đã tính được lưu cột, kèm ảnh chụp đầu vào để tái hiện. */
class PayrollLine extends Model
{
    /** Trường cho phép ghi đè (nhãn hiển thị). Khoá = tên trường; hạn mức nhập giá trị ở PayrollOverrideRequest. */
    public const OVERRIDABLE = [
        'paid_days' => 'Ngày hưởng lương',
        'worked_days' => 'Ngày đi làm',
        'ot_hours_normal' => 'Giờ tăng ca ngày thường',
        'ot_hours_rest' => 'Giờ tăng ca ngày nghỉ',
        'ot_hours_holiday' => 'Giờ tăng ca ngày lễ',
        'night_hours' => 'Giờ làm ban đêm',
        'insured_salary' => 'Lương đóng bảo hiểm',
        'dependents_count' => 'Số người phụ thuộc',
        'kpi_pct' => 'Tỷ lệ đạt KPI (%)',
    ];

    public const MONEY_COLUMNS = ['base_salary', 'insured_salary', 'base_pay', 'ot_pay', 'night_pay', 'allowance_total', 'taxable_allowance', 'exempt_allowance', 'kpi', 'bonus',
        'gross', 'exempt_income', 'taxable_income', 'insurance_employee', 'family_deduction', 'assessable_income', 'pit', 'deductions_after_tax', 'net',
        'insurance_employer', 'union_fund', 'total_cost'];

    /** Cảnh báo chặn chốt. */
    public const BLOCKING_WARNINGS = ['net_negative'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        $casts = [
            'warnings' => 'array', 'insurance_breakdown' => 'array', 'attendance_snapshot' => 'array', 'snapshot' => 'array',
            'is_insured' => 'boolean', 'has_manual' => 'boolean', 'dependents_count' => 'integer',
        ];
        foreach (['standard_days', 'worked_days', 'holiday_worked_days', 'paid_leave_days', 'holiday_days', 'unpaid_leave_days', 'insurance_leave_days', 'paid_days',
            'worked_hours', 'ot_hours_normal', 'ot_hours_rest', 'ot_hours_holiday', 'night_hours'] as $column) {
            $casts[$column] = 'decimal:2';
        }
        foreach (self::MONEY_COLUMNS as $column) {
            $casts[$column] = 'decimal:2';
        }

        return $casts;
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'period_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollLineItem::class, 'line_id')->orderBy('id');
    }

    public function overrides(): HasMany
    {
        return $this->hasMany(PayrollLineOverride::class, 'line_id');
    }

    public function payslip(): HasOne
    {
        return $this->hasOne(Payslip::class, 'payroll_line_id');
    }

    /** Các khoản hiển thị trên phiếu lương: bỏ khoản có show_on_payslip = false (theo ảnh chụp cấu hình) và khoản bằng 0. */
    public function payslipItems(): \Illuminate\Support\Collection
    {
        $hidden = collect($this->snapshot['input']['items'] ?? [])->filter(fn ($i) => array_key_exists('show_on_payslip', $i) && ! $i['show_on_payslip'])->pluck('code')->all();

        return $this->items->reject(fn ($i) => in_array($i->code, $hidden, true) || $i->money() <= 0)->values();
    }

    /** Số nguyên đồng của một cột tiền. */
    public function money(string $column): int
    {
        return (int) round((float) $this->getAttribute($column));
    }

    public function hasBlockingWarning(): bool
    {
        foreach ($this->warnings ?? [] as $warning) {
            if (in_array(explode(':', $warning, 2)[0], self::BLOCKING_WARNINGS, true)) {
                return true;
            }
        }

        return false;
    }

    public static function warningLabel(string $warning): string
    {
        [$code, $detail] = array_pad(explode(':', $warning, 2), 2, '');

        return match ($code) {
            'net_negative' => 'Thực lĩnh âm: các khoản trừ lớn hơn thu nhập, cần chỉnh trước khi chốt',
            'standard_days_assumed' => 'Số ngày công chuẩn tạm tính theo cách cố định của chi nhánh',
            'missing_timesheet_confirmation' => 'Bảng công chưa được nhân viên xác nhận',
            'unmapped_allowance' => 'Phụ cấp "'.$detail.'" chưa khớp khoản lương nào',
            default => $warning,
        };
    }
}
