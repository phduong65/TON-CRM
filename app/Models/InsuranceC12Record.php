<?php

namespace App\Models;

use App\Casts\HrDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Số liệu mẫu C12 nhập tay cho một chi nhánh trong một tháng, kèm file đính kèm (đường dẫn không lộ ra ngoài). */
class InsuranceC12Record extends Model
{
    public const STATUSES = ['matched' => 'Khớp', 'mismatched' => 'Lệch', 'unchecked' => 'Chưa đối soát'];

    protected $guarded = ['id'];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return [
            'period_start' => HrDate::class, 'headcount' => 'integer', 'mismatches' => 'array',
            'insured_salary_fund' => 'decimal:2', 'amount_due' => 'decimal:2', 'amount_paid' => 'decimal:2', 'prior_balance' => 'decimal:2', 'late_interest' => 'decimal:2',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    /** Có nợ: số dư kỳ trước âm hoặc có tiền chậm đóng. */
    public function hasDebt(): bool
    {
        return (float) $this->prior_balance < 0 || (float) $this->late_interest > 0;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->match_status] ?? $this->match_status;
    }
}
