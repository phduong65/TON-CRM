<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeDocumentType extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'has_expiry' => 'boolean',
            'is_active' => 'boolean',
            'applies_to' => 'array',
        ];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function files()
    {
        return $this->hasMany(EmployeeFile::class, 'document_type_id');
    }

    /** Loại giấy tờ này có áp dụng cho nhân viên không (chi nhánh + điều kiện applies_to). */
    public function appliesTo(Employee $employee): bool
    {
        if ($this->branch_id !== null && (int) $this->branch_id !== (int) $employee->branch_id) {
            return false;
        }
        $rule = $this->applies_to ?? [];
        $types = $rule['employment_types'] ?? [];
        if ($types && ! in_array($employee->employment_type, $types, true)) {
            return false;
        }
        if (array_key_exists('is_office', $rule) && $rule['is_office'] !== null && (bool) $employee->is_office !== (bool) $rule['is_office']) {
            return false;
        }
        $positions = array_map('intval', $rule['position_ids'] ?? []);
        if ($positions && ! in_array((int) $employee->position_id, $positions, true)) {
            return false;
        }

        return true;
    }
}
