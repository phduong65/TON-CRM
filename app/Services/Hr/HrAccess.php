<?php

namespace App\Services\Hr;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class HrAccess
{
    /** @param bool $withTrashed gồm cả nhân viên đã xoá mềm (thu hồi tài sản, in phiếu cũ...). */
    public function employees(User $user, bool $withTrashed = false): Builder
    {
        $query = $withTrashed ? Employee::withTrashed() : Employee::query();
        if ($user->can('manage-hr-all-branches')) {
            return $query;
        }
        if ($user->can('view-hr-team') && $user->employee?->branch_id) {
            return $query->where('branch_id', $user->employee->branch_id);
        }

        return $query->where('user_id', $user->id);
    }

    public function employee(User $user, ?Employee $employee, bool $withTrashed = false): void
    {
        abort_unless($employee && $this->employees($user, $withTrashed)->whereKey($employee->id)->exists(), 403);
    }

    /**
     * Endpoint MỞ chứa dữ liệu cá nhân (hợp đồng, hồ sơ): chỉ chính chủ HOẶC người vào được khu vực Nhân sự (access-hr),
     * rồi vẫn áp phạm vi chi nhánh như employee(). Chặn manager/team_leader xem hồ sơ người khác qua URL trực tiếp.
     */
    public function selfOrHr(User $user, ?Employee $employee, bool $withTrashed = false): void
    {
        abort_unless($employee && ((int) $employee->user_id === (int) $user->id || $user->can('access-hr')), 403);
        $this->employee($user, $employee, $withTrashed);
    }

    public function manages(User $user, ?int $branchId, string $permission): bool
    {
        return $user->can($permission) && ($user->can('manage-hr-all-branches')
            || ($branchId !== null && $user->can('view-hr-team') && (int) $user->employee?->branch_id === $branchId));
    }

    public function sensitive(User $user, Employee $employee): bool
    {
        return $user->can('view-sensitive-employee-data') || $employee->user_id === $user->id;
    }

    public function recipients(User $user, array $audience): Collection
    {
        $query = $this->employees($user)->where('is_active', true);
        $target = $audience['target'];
        $ids = array_values(array_unique(array_map('intval', $audience['target_ids'] ?? [])));
        if ($target !== 'all') {
            $column = ['branch' => 'branch_id', 'team' => 'team_id', 'position' => 'position_id', 'employees' => 'id'][$target];
            $allowed = (clone $query)->whereIn($column, $ids)->distinct()->pluck($column)->map(fn ($id) => (int) $id)->all();
            if (! $ids || array_diff($ids, $allowed)) {
                throw ValidationException::withMessages(['target_ids' => 'Đối tượng nhận không thuộc phạm vi quản lý hoặc không có nhân viên đang làm việc.']);
            }
            $query->whereIn($column, $ids);
        }
        $recipients = $query->get(['id', 'user_id', 'branch_id']);
        if ($recipients->isEmpty()) {
            throw ValidationException::withMessages(['target_ids' => 'Không có nhân viên phù hợp để nhận nội dung.']);
        }

        return $recipients;
    }

    public function options(User $user): array
    {
        $employees = $this->employees($user)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'branch_id', 'team_id', 'position_id']);

        return [
            'targetEmployees' => $employees,
            'targetBranches' => Branch::whereIn('id', $employees->pluck('branch_id'))->orderBy('name')->get(),
            'targetTeams' => Team::whereIn('id', $employees->pluck('team_id'))->orderBy('name')->get(),
            'targetPositions' => Position::whereIn('id', $employees->pluck('position_id'))->orderBy('name')->get(),
        ];
    }
}
