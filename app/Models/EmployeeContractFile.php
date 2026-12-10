<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeContractFile extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['file_path'];

    public function contract()
    {
        return $this->belongsTo(EmployeeContract::class, 'employee_contract_id');
    }
}
