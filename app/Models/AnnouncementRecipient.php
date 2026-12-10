<?php

namespace App\Models;

use App\Casts\HrUtcDateTime;
use Illuminate\Database\Eloquent\Model;

class AnnouncementRecipient extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['notified_at' => HrUtcDateTime::class, 'snoozed_until' => HrUtcDateTime::class, 'opened_at' => HrUtcDateTime::class, 'acknowledged_at' => HrUtcDateTime::class];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function announcement()
    {
        return $this->belongsTo(Announcement::class);
    }
}
