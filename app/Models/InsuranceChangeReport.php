<?php

namespace App\Models;

use App\Casts\HrDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Biến động cần báo cơ quan BHXH: tăng mới, giảm, điều chỉnh lương đóng. */
class InsuranceChangeReport extends Model
{
    public const TYPES = ['new' => 'Báo tăng', 'stop' => 'Báo giảm', 'adjust' => 'Điều chỉnh lương đóng'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['period_start' => HrDate::class, 'from_salary' => 'decimal:2', 'to_salary' => 'decimal:2', 'reported_at' => 'datetime',
            'previously_reported_at' => 'datetime', 'resubmit_required' => 'boolean',
            'previous_from_salary' => 'decimal:2', 'previous_to_salary' => 'decimal:2'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function isReported(): bool
    {
        return $this->reported_at !== null;
    }

    /** Đã từng được báo, hoặc đang chờ báo bổ sung: KHÔNG bao giờ bị xoá tự động (lịch sử báo cơ quan BHXH). */
    public function isProtected(): bool
    {
        return $this->reported_at !== null || $this->previously_reported_at !== null || $this->resubmit_required;
    }

    public const RESUBMIT_REASONS = ['changed' => 'Số liệu đổi sau khi tính lại bảng lương', 'invalid' => 'Biến động đã báo không còn đúng sau khi tính lại (cần huỷ hoặc điều chỉnh)'];

    public function typeLabel(): string
    {
        return self::TYPES[$this->change_type] ?? $this->change_type;
    }
}
