<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một khoản (phụ cấp, KPI, thưởng, khấu trừ) trên dòng lương. */
class PayrollLineItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2', 'taxable_amount' => 'decimal:2', 'exempt_amount' => 'decimal:2', 'auto_amount' => 'decimal:2', 'is_manual' => 'boolean',
        ];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(PayrollLine::class, 'line_id');
    }

    public function money(string $column = 'amount'): int
    {
        return (int) round((float) $this->getAttribute($column));
    }
}
