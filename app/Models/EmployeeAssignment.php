<?php

namespace App\Models;

use App\Casts\HrUtcDateTime;
use Illuminate\Database\Eloquent\Model;

class EmployeeAssignment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_from' => HrUtcDateTime::class, 'effective_to' => HrUtcDateTime::class];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function team()
    {
        return $this->belongsTo(Team::class)->withTrashed();
    }

    public function position()
    {
        return $this->belongsTo(Position::class);
    }
}
