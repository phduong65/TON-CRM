<?php

namespace App\Models;

use App\Casts\HrDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một dòng trong danh sách đóng BHXH của tháng: ảnh chụp số đã có trên bảng lương đã chốt. */
class InsuranceMonthlyLine extends Model
{
    public const SKIP_REASONS = [
        'not_insured' => 'Không thuộc diện đóng bảo hiểm (loại hợp đồng hoặc cơ cấu nhân sự)',
        'unpaid_leave' => 'Nghỉ không lương liên tục quá ngưỡng',
        'no_breakdown' => 'Bảng lương không có số liệu bảo hiểm',
    ];

    public const CHANGE_TYPES = ['new' => 'Báo tăng', 'stop' => 'Báo giảm', 'adjust' => 'Điều chỉnh lương đóng', 'none' => 'Không đổi'];

    /** Các cột tiền (decimal 15,2). */
    public const MONEY_COLUMNS = ['insured_salary', 'base_social', 'base_unemployment', 'emp_retirement', 'emp_health', 'emp_unemployment',
        'er_sickness', 'er_retirement', 'er_occupational', 'er_health', 'er_unemployment', 'er_union_fund', 'employee_total', 'employer_total', 'total', 'previous_insured_salary'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        $casts = ['period_start' => HrDate::class, 'is_insured' => 'boolean'];
        foreach (self::MONEY_COLUMNS as $column) {
            $casts[$column] = 'decimal:2';
        }

        return $casts;
    }

    /** Chỉ dòng của kỳ đã chốt: kỳ đã mở lại mà dòng cũ chưa kịp xoá (listener lỗi) không được hiện ra. */
    public function scopeFrozenPeriod($query)
    {
        return $query->whereHas('period', fn ($q) => $q->whereIn('status', PayrollPeriod::FROZEN_STATUSES));
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'period_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function skipReasonLabel(): ?string
    {
        return $this->skip_reason ? (self::SKIP_REASONS[$this->skip_reason] ?? $this->skip_reason) : null;
    }
}
