<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Holiday extends Model
{
    protected $fillable = [
        'date',
        'name',
        'applies_to_all',
        'is_paid',
        'bonus_amount',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'date'           => 'date:Y-m-d',
            'applies_to_all' => 'boolean',
            'is_paid'        => 'boolean',
            'bonus_amount'   => 'decimal:2',
            'is_active'      => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Các bộ phận (team) mà ngày lễ áp dụng — mỗi team đã gắn 1 chi nhánh. */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'holiday_teams')->withTimestamps();
    }

    /** Nhân viên được chỉ định riêng (giới hạn trong bộ phận đã chọn). */
    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'holiday_employees')->withTimestamps();
    }

    /**
     * Ngày lễ này có áp dụng cho nhân viên $employee không: hoặc áp dụng toàn công ty
     * (applies_to_all), hoặc bộ phận (team_id) của nhân viên nằm trong danh sách team đã chọn.
     * Nếu bộ phận đó có nhân viên được chỉ định riêng thì chỉ những nhân viên đó mới được nghỉ.
     * Truyền sẵn $teamIds / $employeeScope (['employee_id' => team_id], đã load) để tránh N+1.
     */
    public function appliesToEmployee(Employee $employee, ?array $teamIds = null, ?array $employeeScope = null): bool
    {
        if ($this->applies_to_all) {
            return true;
        }

        $teamIds ??= $this->teams()->pluck('teams.id')->all();

        if ($employee->team_id === null || !in_array($employee->team_id, $teamIds, true)) {
            return false;
        }

        $employeeScope ??= $this->employees()->pluck('employees.team_id', 'employees.id')->all();

        // Bộ phận bị giới hạn khi có ít nhất 1 nhân viên của nó được chỉ định.
        if (!in_array($employee->team_id, $employeeScope, true)) {
            return true;
        }

        return array_key_exists($employee->id, $employeeScope);
    }
}
