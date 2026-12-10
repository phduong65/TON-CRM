<?php

namespace App\Models;

use App\Casts\HrDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetAssignment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['assigned_on' => HrDate::class, 'returned_on' => HrDate::class];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withTrashed();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function handoverDocument(): BelongsTo
    {
        return $this->belongsTo(AssetHandoverDocument::class, 'handover_document_id');
    }

    public function returnDocument(): BelongsTo
    {
        return $this->belongsTo(AssetHandoverDocument::class, 'return_document_id');
    }
}
