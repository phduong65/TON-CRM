<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Người được giao duyệt đơn nghỉ phép và yêu cầu của một đội nhóm (chỉ cộng thêm, xem TeamApproverResolver). */
class TeamLeaveApprover extends Model
{
    protected $fillable = ['team_id', 'user_id', 'created_by'];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
