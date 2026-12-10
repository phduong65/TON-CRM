<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContractCompanySetting extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['pay_day' => 'integer'];
    }
}
