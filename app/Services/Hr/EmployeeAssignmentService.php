<?php

namespace App\Services\Hr;

use App\Models\Employee;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeAssignmentService
{
    public function update(Employee $employee, array $attributes, string $reason, ?User $actor): Employee
    {
        return DB::transaction(function () use ($employee, $attributes, $reason, $actor) {
            $record = Employee::lockForUpdate()->findOrFail($employee->id);
            $fields = ['branch_id', 'team_id', 'position_id'];
            $before = $record->only($fields);
            $record->fill($attributes);
            if ($record->team_id && ! Team::whereKey($record->team_id)->where('branch_id', $record->branch_id)->exists()) {
                throw ValidationException::withMessages(['team_id' => 'Đội nhóm phải thuộc chi nhánh được chọn.']);
            }
            if (! $record->assignments()->exists()) {
                $record->assignments()->create($before + ['effective_from' => now()->utc(),
                    'reason' => 'Snapshot dữ liệu hiện có; không suy diễn lịch sử', 'actor_id' => $actor?->id]);
            }
            $changed = $record->isDirty($fields);
            if ($changed) {
                $record->assignments()->whereNull('effective_to')->update(['effective_to' => now()->utc()]);
            }
            $record->save();
            if ($changed) {
                $record->assignments()->create($record->only($fields) + ['effective_from' => now()->utc(), 'reason' => $reason, 'actor_id' => $actor?->id]);
            }

            return $record;
        });
    }
}
