<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Team extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'branch_id',
        'is_office',
        'description',
        'is_active',
        'parent_id',
        'headcount_quota',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_office' => 'boolean',
            'is_active' => 'boolean',
            'headcount_quota' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function activeEmployees(): HasMany
    {
        return $this->hasMany(Employee::class)->where('is_active', true);
    }

    /**
     * ID mọi team con cháu (cùng chi nhánh). Một query, duyệt BFS trong bộ nhớ.
     *
     * @return array<int, int>
     */
    public function descendantIds(): array
    {
        $rows = self::query()->where('branch_id', $this->branch_id)->whereNotNull('parent_id')->get(['id', 'parent_id']);
        $byParent = $rows->groupBy('parent_id');
        $result = [];
        $queue = [$this->id];
        $seen = [$this->id => true];
        while ($queue) {
            $current = array_shift($queue);
            foreach ($byParent->get($current, []) as $child) {
                if (isset($seen[$child->id])) {
                    continue;
                }
                $seen[$child->id] = true;
                $result[] = (int) $child->id;
                $queue[] = (int) $child->id;
            }
        }

        return $result;
    }

    public function leaveApprovers(): HasMany
    {
        return $this->hasMany(TeamLeaveApprover::class);
    }

    public function coverageRequirements(): HasMany
    {
        return $this->hasMany(ShiftCoverageRequirement::class);
    }

}
