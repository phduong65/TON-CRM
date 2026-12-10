<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Lô chi lương của một kỳ: chuyển khoản hoặc tiền mặt. Thông tin ngân hàng nằm ở dòng (ảnh chụp mã hoá). */
class PayrollPayoutBatch extends Model
{
    public const TYPES = ['bank' => 'Chuyển khoản', 'cash' => 'Tiền mặt'];

    public const STATUSES = ['draft' => 'Nháp', 'exported' => 'Đã xuất file', 'paid' => 'Đã chi', 'void' => 'Đã huỷ'];

    /** Trạng thái còn hiệu lực (giữ chỗ cho dòng lương). */
    public const ACTIVE_STATUSES = ['draft', 'exported', 'paid'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['total_amount' => 'decimal:2', 'person_count' => 'integer', 'exported_at' => 'datetime', 'paid_at' => 'datetime', 'voided_at' => 'datetime'];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'period_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollPayoutLine::class, 'batch_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function isVoid(): bool
    {
        return $this->status === 'void';
    }

    public function canVoid(): bool
    {
        return in_array($this->status, ['draft', 'exported'], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** Tổng tiền là số nguyên đồng. */
    public function total(): int
    {
        return (int) round((float) $this->total_amount);
    }
}
