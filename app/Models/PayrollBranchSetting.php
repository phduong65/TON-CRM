<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cài đặt tính lương riêng từng chi nhánh (vùng, cách tính ngày công chuẩn, hạn xử lý...). */
class PayrollBranchSetting extends Model
{
    public const REGIONS = ['I' => 'Vùng I', 'II' => 'Vùng II', 'III' => 'Vùng III', 'IV' => 'Vùng IV'];

    public const DAYS_MODES = ['builder' => 'Theo bảng công (mặc định)', 'fixed' => 'Số ngày cố định', 'schedule' => 'Theo lịch xếp ca'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'standard_days_fixed' => 'decimal:2', 'standard_hours_per_day' => 'decimal:2', 'attendance_mismatch_threshold_days' => 'decimal:2',
            'require_timesheet_confirmation' => 'boolean', 'require_separate_approver' => 'boolean', 'night_premium_enabled' => 'boolean',
            'payslip_email_include_amounts' => 'boolean',
        ];
    }

    /** Giá trị mặc định khi chi nhánh chưa lưu cài đặt (khớp default của bảng; vùng lương để trống). */
    public static function defaults(): array
    {
        return [
            'wage_region' => null, 'standard_days_mode' => 'builder', 'standard_days_fixed' => null, 'standard_hours_per_day' => 8,
            'staffing_due_day' => null, 'pay_day' => null, 'require_timesheet_confirmation' => true, 'require_separate_approver' => true,
            'night_premium_enabled' => false, 'payslip_question_days' => 5, 'attendance_mismatch_threshold_days' => 0.5, 'payslip_email_include_amounts' => false,
        ];
    }

    public static function forBranch(int $branchId): self
    {
        return static::query()->where('branch_id', $branchId)->first() ?? new static(self::defaults() + ['branch_id' => $branchId]);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }
}
