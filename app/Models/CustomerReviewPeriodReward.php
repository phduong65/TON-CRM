<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerReviewPeriodReward extends Model
{
    protected $fillable = [
        'employee_id', 'period_type', 'period_key', 'period_start', 'period_end',
        'good_count', 'total_count', 'points', 'reward_id',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date:Y-m-d',
            'period_end'   => 'date:Y-m-d',
            'good_count'   => 'integer',
            'total_count'  => 'integer',
            'points'       => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function reward(): BelongsTo
    {
        return $this->belongsTo(Reward::class);
    }
}
