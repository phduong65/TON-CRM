<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HrTaskResolution extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'resolved_at' => 'datetime'];
    }

    public function resolver()
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
