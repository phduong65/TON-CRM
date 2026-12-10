<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lịch sử chuyển trạng thái kỳ lương (chốt, duyệt, mở lại...). Không có updated_at. */
class PayrollPeriodEvent extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = ['created' => 'Tạo kỳ lương', 'calculated' => 'Tính lương', 'locked' => 'Chốt bảng lương', 'approved' => 'Duyệt bảng lương', 'reopened' => 'Mở lại', 'paid' => 'Đã chi trả'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['totals_before' => 'array', 'created_at' => 'datetime'];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'period_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
