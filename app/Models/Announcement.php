<?php

namespace App\Models;

use App\Casts\HrUtcDateTime;
use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['image_path'];

    protected function casts(): array
    {
        return ['audience' => 'array', 'requires_acknowledgement' => 'boolean',
            'scheduled_at' => HrUtcDateTime::class, 'sent_at' => HrUtcDateTime::class];
    }

    public function recipients()
    {
        return $this->hasMany(AnnouncementRecipient::class);
    }

    public function documentVersion()
    {
        return $this->belongsTo(DocumentVersion::class);
    }
}
