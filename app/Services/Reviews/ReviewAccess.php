<?php

namespace App\Services\Reviews;

use App\Models\Branch;
use App\Models\CustomerReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Phạm vi đánh giá khách theo chi nhánh (cùng mẫu AssetAccess/HrAccess: chi nhánh của user = employees.user_id → branch_id).
 * Quyền `view-all-branch-customer-reviews` (admin, director) = mọi chi nhánh, kể cả review chưa xác định chi nhánh.
 * Người khác chỉ thấy/huỷ/gán review của chi nhánh mình; user không gắn nhân viên → không thấy gì.
 */
class ReviewAccess
{
    public const ALL_BRANCHES_PERMISSION = 'view-all-branch-customer-reviews';

    /** null = mọi chi nhánh; mảng rỗng = không có chi nhánh nào. */
    public function branchIds(User $user): ?array
    {
        if ($user->can(self::ALL_BRANCHES_PERMISSION)) {
            return null;
        }
        $branchId = $user->employee?->branch_id;

        return $branchId ? [(int) $branchId] : [];
    }

    public function scope(Builder $query, User $user): Builder
    {
        $ids = $this->branchIds($user);

        return $ids === null ? $query : $query->whereIn($query->getModel()->getTable() . '.branch_id', $ids);
    }

    public function canAccess(User $user, CustomerReview $review): bool
    {
        $ids = $this->branchIds($user);

        return $ids === null || ($review->branch_id !== null && in_array((int) $review->branch_id, $ids, true));
    }

    /** @return Collection<int, Branch> */
    public function branches(User $user): Collection
    {
        $query = Branch::where('is_active', true)->orderBy('name');
        $ids = $this->branchIds($user);

        return ($ids === null ? $query : $query->whereIn('id', $ids))->get(['id', 'name', 'code']);
    }
}
