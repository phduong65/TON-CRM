<?php

namespace App\Models;

use App\Casts\HrDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Phiếu bàn giao/thu hồi: bất biến sau khi lập (không soft delete, không có luồng sửa). */
class AssetHandoverDocument extends Model
{
    public const KINDS = ['handover' => 'Biên bản bàn giao tài sản', 'return' => 'Biên bản thu hồi tài sản'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issued_on' => HrDate::class, 'employee_snapshot' => 'array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function handoverItems(): HasMany
    {
        return $this->hasMany(AssetAssignment::class, 'handover_document_id');
    }

    public function returnItems(): HasMany
    {
        return $this->hasMany(AssetAssignment::class, 'return_document_id');
    }

    /** Các lượt giao thuộc phiếu này (phiếu bàn giao hoặc phiếu thu hồi). */
    public function assignments(): HasMany
    {
        return $this->kind === 'return'
            ? $this->hasMany(AssetAssignment::class, 'return_document_id')
            : $this->hasMany(AssetAssignment::class, 'handover_document_id');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}
