<?php

namespace App\Models;

use App\Casts\HrDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Cơ cấu nhân sự tháng của một chi nhánh (bảng lương dự kiến). Đã duyệt thì chỉ đọc. */
class PayrollStaffingSheet extends Model
{
    public const STATUSES = ['draft' => 'Bản nháp', 'approved' => 'Đã duyệt'];

    public const SOURCES = ['contracts' => 'Từ hợp đồng hiện hành', 'previous' => 'Sao chép tháng trước', 'manual' => 'Tạo trống, thêm tay'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['period_start' => HrDate::class, 'due_on' => HrDate::class, 'approved_at' => 'datetime', 'reopened_count' => 'integer'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollStaffingLine::class, 'sheet_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function periodLabel(): string
    {
        return $this->period_start->format('m/Y');
    }
}
