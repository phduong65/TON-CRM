<?php

namespace App\Models;

use App\Casts\HrDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Phiếu lương đã phát cho nhân viên. Số tiền luôn đọc từ dòng lương đã chốt (payroll_line). */
class Payslip extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime', 'emailed_at' => 'datetime', 'app_notified_at' => 'datetime', 'first_viewed_at' => 'datetime',
            'last_viewed_at' => 'datetime', 'revoked_at' => 'datetime', 'question_deadline' => HrDate::class,
            'version' => 'integer', 'view_count' => 'integer',
        ];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(PayrollLine::class, 'payroll_line_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'period_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function questions(): HasMany
    {
        return $this->hasMany(PayslipQuestion::class);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    /** Còn nhận câu hỏi: chưa thu hồi và chưa quá hạn hỏi. */
    public function canAsk(): bool
    {
        return ! $this->isRevoked() && ($this->question_deadline === null || ! $this->question_deadline->lt(today()));
    }
}
