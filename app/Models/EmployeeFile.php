<?php

namespace App\Models;

use App\Casts\HrDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeFile extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return ['expires_on' => HrDate::class];
    }

    public function documentType()
    {
        return $this->belongsTo(EmployeeDocumentType::class, 'document_type_id')->withTrashed();
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
