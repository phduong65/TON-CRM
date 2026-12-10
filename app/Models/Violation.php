<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Violation extends Model
{
    protected $fillable = [
        'name',
        'description',
        'severity',
        'regulation_id',
        'penalty_type',
        'points_deducted',
        'money_deducted',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active'       => 'boolean',
            'is_system'       => 'boolean',
            'points_deducted' => 'integer',
            'money_deducted'  => 'decimal:2',
        ];
    }

    /**
     * Vi phạm hệ thống (`is_system`, do ReviewIntegrationSeeder đặt): chỉ dùng cho phiếu phạt tự động từ đánh giá khách.
     * Không cho chọn khi tạo phiếu tay, không sửa/xoá qua UI hay import (xoá cascade xoá phiếu).
     * Cờ không nằm trong $fillable nên không thể đổi qua mass assignment.
     */
    public function scopeSelectableManually(Builder $query): Builder
    {
        return $query->where('violations.is_system', false);
    }

    public function isSystem(): bool
    {
        return (bool) $this->is_system;
    }

    public function regulation(): BelongsTo
    {
        return $this->belongsTo(Regulation::class);
    }

    public function penalties(): HasMany
    {
        return $this->hasMany(Penalty::class);
    }
}
