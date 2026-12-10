<?php

namespace App\Services\Hr\Assets;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Phạm vi tài sản theo chi nhánh, dùng cùng quy tắc với HrAccess. */
class AssetAccess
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
