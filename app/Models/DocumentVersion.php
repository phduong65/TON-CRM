<?php

namespace App\Models;

use App\Casts\HrDate;
use App\Casts\HrUtcDateTime;
use Illuminate\Database\Eloquent\Model;

class DocumentVersion extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return ['audience' => 'array', 'published_at' => HrUtcDateTime::class, 'requires_acknowledgement' => 'boolean',
            'effective_from' => HrDate::class, 'effective_to' => HrDate::class, 'due_on' => HrDate::class];
    }

    public function document()
    {
        return $this->belongsTo(Document::class);
    }

    public function recipients()
    {
        return $this->hasMany(DocumentRecipient::class);
    }

    public function isEffective(): bool
    {
        $today = now()->toDateString();

        return $this->published_at !== null && $this->document && ! $this->document->archived_at
            && $this->effective_from->toDateString() <= $today
            && (! $this->effective_to || $this->effective_to->toDateString() >= $today);
    }
}
