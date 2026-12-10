<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Giá trị ghi đè một trường chấm công/đầu vào của dòng lương, bắt buộc có lý do. */
class PayrollLineOverride extends Model
{
    protected $guarded = ['id'];

    public function line(): BelongsTo
    {
        return $this->belongsTo(PayrollLine::class, 'line_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
