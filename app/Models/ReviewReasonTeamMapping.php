<?php

namespace App\Models;

use Database\Factories\ReviewReasonTeamMappingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewReasonTeamMapping extends Model
{
    /** @use HasFactory<ReviewReasonTeamMappingFactory> */
    use HasFactory;

    protected $fillable = ['branch_id', 'reason_category', 'team_id'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
