<?php

namespace App\Models;

use App\Casts\HrDate;
use Illuminate\Database\Eloquent\Model;

class EmployeeProfile extends Model
{
    protected $guarded = ['id'];

    public const SENSITIVE_FIELDS = ['identity_number', 'identity_issued_on', 'tax_number', 'insurance_number', 'bank_name', 'bank_account', 'bank_account_holder', 'bank_branch', 'salary_payment_method', 'dependents_count', 'young_children_count'];

    public const PAYMENT_METHODS = ['bank' => 'Chuyển khoản', 'cash' => 'Tiền mặt'];

    protected $hidden = self::SENSITIVE_FIELDS;

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    protected function casts(): array
    {
        return ['date_of_birth' => HrDate::class, 'identity_issued_on' => HrDate::class,
            'dependents_count' => 'integer', 'young_children_count' => 'integer', 'identity_number' => 'encrypted', 'tax_number' => 'encrypted',
            'insurance_number' => 'encrypted', 'bank_name' => 'encrypted', 'bank_account' => 'encrypted', 'bank_account_holder' => 'encrypted'];
    }
}
