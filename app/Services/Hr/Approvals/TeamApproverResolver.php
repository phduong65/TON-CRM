<?php

namespace App\Services\Hr\Approvals;

use App\Models\Employee;
use App\Models\TeamLeaveApprover;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;

/**
 * Người duyệt đơn nghỉ phép / yêu cầu theo đội nhóm. CHỈ CỘNG THÊM: ai đã có quyền duyệt toàn hệ thống
 * (approve-leave-requests / approve-staff-requests) vẫn duyệt mọi đơn y như trước; bảng
 * team_leave_approvers trống thì mọi luồng không đổi. Không áp dụng cho đơn đổi ca.
 * Kết quả memo trong từng instance (mỗi request giải một instance mới).
 */
class TeamApproverResolver
{
    public const TEAM_PERMISSION = 'approve-team-requests';

    /** Quyền duyệt toàn hệ thống — người có một trong các quyền này đủ điều kiện làm người duyệt của đội. */
    public const GLOBAL_PERMISSIONS = ['approve-leave-requests', 'approve-staff-requests'];

    /** @var array<int, list<int>> */
    private array $teamIds = [];

    /** @return list<int> ID các đội nhóm mà $user được giao duyệt (1 query, memo). */
    public function teamIdsFor(User $user): array
    {
        return $this->teamIds[$user->id] ??= TeamLeaveApprover::query()->where('user_id', $user->id)
            ->pluck('team_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Có quyền approve-team-requests và được giao ít nhất một đội nhóm. */
    public function isTeamApprover(User $user): bool
    {
        return $user->can(self::TEAM_PERMISSION) && $this->teamIdsFor($user) !== [];
    }

    /**
     * Quyền toàn hệ thống → luôn được (giống hệt hành vi cũ, kể cả tự duyệt đơn của mình).
     * Ngược lại phải là người duyệt của đúng đội nhóm của nhân viên và không phải đơn của chính mình.
     */
    public function canApprove(User $user, ?Employee $employee, string $globalPermission): bool
    {
        if ($user->can($globalPermission)) {
            return true;
        }

        return $employee !== null
            && $employee->team_id !== null
            && $employee->user_id !== $user->id
            && $user->can(self::TEAM_PERMISSION)
            && in_array((int) $employee->team_id, $this->teamIdsFor($user), true);
    }

    /** Subquery id nhân viên thuộc các đội mà $user duyệt (không gồm chính $user). */
    public function teamEmployeeIds(User $user): Builder
    {
        return Employee::query()->whereIn('team_id', $this->teamIdsFor($user))
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))
            ->select('id');
    }

    /** Phạm vi danh sách của người duyệt theo đội: đơn của chính mình ∪ đơn của nhân viên trong đội mình duyệt. */
    public function scopeTeamRequests(Builder $query, User $user, ?int $ownEmployeeId, string $column = 'employee_id'): Builder
    {
        return $query->where(function ($q) use ($user, $ownEmployeeId, $column) {
            $q->where($column, $ownEmployeeId ?? 0)->orWhereIn($column, $this->teamEmployeeIds($user));
        });
    }

    /**
     * Người duyệt theo đội của nhân viên, để thêm vào danh sách nhận thông báo.
     *
     * @return Collection<int, int>
     */
    public function approverUserIds(?Employee $employee): Collection
    {
        if (! $employee || ! $employee->team_id) {
            return collect();
        }
        $ids = TeamLeaveApprover::query()->where('team_id', $employee->team_id)->pluck('user_id');
        if ($ids->isEmpty()) {
            return collect();
        }

        return User::query()->whereIn('id', $ids)->where('status', 'active')->get()
            ->filter(fn (User $u) => $u->can(self::TEAM_PERMISSION) && $u->id !== $employee->user_id)
            ->pluck('id')->values();
    }

    /**
     * Tài khoản đủ điều kiện làm người duyệt: đang hoạt động và có approve-team-requests
     * hoặc một quyền duyệt toàn hệ thống (trực tiếp hoặc qua vai trò).
     */
    public function candidateUsers(): Builder
    {
        $permissionIds = Permission::query()->whereIn('name', [self::TEAM_PERMISSION, ...self::GLOBAL_PERMISSIONS])->pluck('id');

        return User::query()->where('users.status', 'active')->where(function ($q) use ($permissionIds) {
            $q->whereHas('permissions', fn ($p) => $p->whereIn('permissions.id', $permissionIds))
                ->orWhereHas('roles', fn ($r) => $r->whereHas('permissions', fn ($p) => $p->whereIn('permissions.id', $permissionIds)));
        });
    }
}
