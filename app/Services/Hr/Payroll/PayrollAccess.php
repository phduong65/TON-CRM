<?php

namespace App\Services\Hr\Payroll;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** Phạm vi chi nhánh của người dùng khi xem thiết lập lương (cùng quy tắc với HrAccess). */
class PayrollAccess
{
    /** null = mọi chi nhánh; mảng rỗng = không có chi nhánh nào. */
    public function branchIds(User $user): ?array
    {
        if ($user->can('manage-hr-all-branches')) {
            return null;
        }
        if ($user->can('view-hr-team') && $user->employee?->branch_id) {
            return [(int) $user->employee->branch_id];
        }

        return [];
    }

    /** @return Collection<int, Branch> */
    public function branches(User $user): Collection
    {
        $ids = $this->branchIds($user);
        $query = Branch::query()->orderBy('name');

        return $ids === null ? $query->get() : $query->whereIn('id', $ids)->get();
    }

    public function canSee(User $user, ?int $branchId): bool
    {
        $ids = $this->branchIds($user);

        return $branchId === null || $ids === null || in_array($branchId, $ids, true);
    }
}
