<?php

namespace App\Models;

use Database\Factories\CustomerReviewFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomerReview extends Model
{
    /** @use HasFactory<CustomerReviewFactory> */
    use HasFactory, SoftDeletes;

    public const STATUS_SCORED = 'scored';
    public const STATUS_RECORDED = 'recorded_no_points';
    public const STATUS_UNASSIGNED = 'unassigned';
    public const STATUS_DUPLICATE_SESSION = 'duplicate_session';
    public const STATUS_VOIDED = 'voided';

    protected $fillable = [
        'reference_code',
        'integration_client_id',
        'source_system',
        'event_id',
        'external_session_id',
        'scoring_key',
        'branch_id',
        'branch_code_raw',
        'source',
        'rating',
        'sentiment',
        'reason_category',
        'issue_tags',
        'category_ratings',
        'comment',
        'table_label',
        'occurred_at',
        'business_date',
        'served_by_raw',
        'integrity_flags',
        'status',
        'points_total',
        'capped',
        'payload',
        'voided_at',
        'voided_by',
        'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'rating'           => 'integer',
            'issue_tags'       => 'array',
            'category_ratings' => 'array',
            'served_by_raw'    => 'array',
            'integrity_flags'  => 'array',
            'payload'          => 'array',
            'occurred_at'      => 'datetime',
            'business_date'    => 'date:Y-m-d',
            'voided_at'        => 'datetime',
            'points_total'     => 'integer',
            'capped'           => 'boolean',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(IntegrationClient::class, 'integration_client_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function effects(): HasMany
    {
        return $this->hasMany(CustomerReviewEffect::class);
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function isVoided(): bool
    {
        return $this->status === self::STATUS_VOIDED;
    }

    /**
     * Sinh mã "CRV-YYYYMM-XXXX" tiếp theo trong tháng (MAX số thứ tự, tính cả bản ghi đã xoá mềm).
     * Đụng mã khi đồng thời → unique constraint, service sẽ thử lại cả giao dịch.
     */
    public static function nextReferenceCode(): string
    {
        $prefix = 'CRV-' . now()->format('Ym') . '-';

        $maxSeq = static::withTrashed()
            ->where('reference_code', 'like', $prefix . '%')
            ->pluck('reference_code')
            ->map(fn ($c) => (int) substr($c, strlen($prefix)))
            ->max();

        return $prefix . str_pad((string) (($maxSeq ?? 0) + 1), 4, '0', STR_PAD_LEFT);
    }
}
