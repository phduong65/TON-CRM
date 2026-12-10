<?php

namespace App\Models;

use App\Casts\HrDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kỳ lương của một chi nhánh trong một tháng. Chỉ kỳ "open" mới được tính lại; từ "locked" trở đi mọi số lấy từ cột đã lưu. */
class PayrollPeriod extends Model
{
    public const STATUSES = ['open' => 'Đang mở', 'locked' => 'Đã chốt', 'approved' => 'Đã duyệt', 'paid' => 'Đã chi trả'];

    public const FROZEN_STATUSES = ['locked', 'approved', 'paid'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_start' => HrDate::class, 'period_end' => HrDate::class, 'pay_date' => HrDate::class,
            'calculated_at' => 'datetime', 'locked_at' => 'datetime', 'approved_at' => 'datetime', 'paid_at' => 'datetime',
            'reopened_count' => 'integer', 'uses_unverified_parameters' => 'boolean',
            'parameter_versions' => 'array', 'totals' => 'array',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function sheet(): BelongsTo
    {
        return $this->belongsTo(PayrollStaffingSheet::class, 'staffing_sheet_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class, 'period_id');
    }

    public function insuranceLines(): HasMany
    {
        return $this->hasMany(InsuranceMonthlyLine::class, 'period_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(PayrollPeriodEvent::class, 'period_id');
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class, 'period_id');
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function calculator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'calculated_by');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function isLocked(): bool
    {
        return $this->status === 'locked';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    /** Kỳ đã duyệt hoặc đã chi trả: vẫn được phát phiếu lương, gửi email, in phiếu (kỳ paid không mở lại được nên không được khoá đường này). */
    public function allowsPayslips(): bool
    {
        return in_array($this->status, ['approved', 'paid'], true);
    }

    public function isFrozen(): bool
    {
        return in_array($this->status, self::FROZEN_STATUSES, true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function periodLabel(): string
    {
        return $this->period_start->format('m/Y');
    }

    /** Khoá phiên bản tham số đã dùng: key => id phiên bản. */
    public function usedVersionIds(): array
    {
        $ids = [];
        foreach ($this->parameter_versions ?? [] as $key => $row) {
            $ids[$key] = (int) ($row['id'] ?? 0);
        }

        return $ids;
    }
}
