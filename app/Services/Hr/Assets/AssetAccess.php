<?php

namespace App\Services\Hr\Assets;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Phạm vi tài sản, độc lập với khu vực Nhân sự (không cần access-hr / view-hr-team).
 * Mặc định: chi nhánh của tài khoản. Toàn hệ thống: manage-assets-all-branches (hoặc manage-hr-all-branches).
 */
class AssetAccess
{
    /** null = mọi chi nhánh; mảng rỗng = không có chi nhánh nào. */
    public function branchIds(User $user): ?array
    {
        if ($user->canAny(['manage-assets-all-branches', 'manage-hr-all-branches'])) {
            return null;
        }

        return $user->employee?->branch_id ? [(int) $user->employee->branch_id] : [];
    }

    /** $branchId null = dữ liệu dùng chung mọi chi nhánh, chỉ người có phạm vi toàn hệ thống được sửa. */
    public function manages(User $user, ?int $branchId, string $permission): bool
    {
        $ids = $this->branchIds($user);

        return $user->can($permission) && ($ids === null || ($branchId !== null && in_array($branchId, $ids, true)));
    }

    /** Nhân viên được chọn khi bàn giao/thu hồi. $withTrashed gồm cả nhân viên đã xoá mềm. */
    public function employees(User $user, bool $withTrashed = false): Builder
    {
        $query = $withTrashed ? Employee::withTrashed() : Employee::query();
        $ids = $this->branchIds($user);

        return $ids === null ? $query : $query->whereIn('branch_id', $ids);
    }

    public function employee(User $user, ?Employee $employee, bool $withTrashed = false): void
    {
        abort_unless($employee && $this->employees($user, $withTrashed)->whereKey($employee->id)->exists(), 403);
    }

    public function assets(User $user): Builder
    {
        $query = Asset::query();
        $ids = $this->branchIds($user);

        return $ids === null ? $query : $query->whereIn('assets.branch_id', $ids);
    }

    public function asset(User $user, Asset $asset): void
    {
        $ids = $this->branchIds($user);
        abort_unless($ids === null || in_array((int) $asset->branch_id, $ids, true), 403);
    }

    /** @return Collection<int, Branch> */
    public function branches(User $user): Collection
    {
        $ids = $this->branchIds($user);
        $query = Branch::query()->orderBy('name');

        return $ids === null ? $query->get() : $query->whereIn('id', $ids)->get();
    }
}
