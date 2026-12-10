<?php

namespace App\Models;

use App\Casts\HrDate;
use App\Services\Hr\Assets\AssetValuationService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Asset extends Model
{
    use SoftDeletes;

    public const STATUSES = [
        'stock' => 'Trong kho',
        'in_use' => 'Đang sử dụng',
        'repair' => 'Đang sửa chữa',
        'lost' => 'Mất',
        'disposed' => 'Đã thanh lý',
    ];

    public const CONDITIONS = ['Mới', 'Tốt', 'Cũ', 'Hỏng nhẹ', 'Hỏng nặng'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'purchase_date' => HrDate::class, 'disposed_on' => HrDate::class, 'renewal_date' => HrDate::class,
            'original_value' => 'decimal:2', 'renewal_cost' => 'decimal:2',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id')->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class);
    }

    public function openAssignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class)->whereNull('returned_on');
    }

    public function isDigital(): bool
    {
        return $this->type === 'digital';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function residualValue(?CarbonInterface $asOf = null): float
    {
        return app(AssetValuationService::class)->residual($this, $asOf);
    }
}
