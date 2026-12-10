<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeDocumentWaiver extends Model
{
    protected $guarded = ['id'];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function documentType()
    {
        return $this->belongsTo(EmployeeDocumentType::class, 'document_type_id')->withTrashed();
    }
}
