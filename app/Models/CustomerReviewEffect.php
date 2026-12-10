<?php

namespace App\Models;

use Database\Factories\CustomerReviewEffectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerReviewEffect extends Model
{
    /** @use HasFactory<CustomerReviewEffectFactory> */
    use HasFactory;

    protected $fillable = [
        'customer_review_id',
        'employee_id',
        'team_id',
        'kind',
        'points',
        'penalty_id',
        'reward_id',
        'month',
        'year',
        'shift_name',
    ];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'month'  => 'integer',
            'year'   => 'integer',
        ];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(CustomerReview::class, 'customer_review_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function penalty(): BelongsTo
    {
        return $this->belongsTo(Penalty::class);
    }

    public function reward(): BelongsTo
    {
        return $this->belongsTo(Reward::class);
    }
}
