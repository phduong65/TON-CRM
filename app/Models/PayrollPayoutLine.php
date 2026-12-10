<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một khoản chi cho một dòng lương. Tên ngân hàng, số tài khoản, chủ tài khoản là ảnh chụp mã hoá lúc lập lô. */
class PayrollPayoutLine extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['bank_name', 'bank_account', 'account_holder'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'received_at' => 'datetime', 'bank_name' => 'encrypted', 'bank_account' => 'encrypted', 'account_holder' => 'encrypted'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(PayrollPayoutBatch::class, 'batch_id');
    }

    public function payrollLine(): BelongsTo
    {
        return $this->belongsTo(PayrollLine::class, 'payroll_line_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function amountMoney(): int
    {
        return (int) round((float) $this->amount);
    }

    /** Số tài khoản che, chỉ giữ 4 số cuối. */
    public function maskedAccount(): string
    {
        return $this->bank_account_last4 ? '****'.$this->bank_account_last4 : '—';
    }
}
