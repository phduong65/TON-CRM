<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class OnboardingTemplate extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scope' => 'array', 'is_active' => 'boolean', 'auto_start' => 'boolean'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(OnboardingTemplateTask::class, 'template_id')->orderBy('sort_order')->orderBy('id');
    }

    public function onboardings(): HasMany
    {
        return $this->hasMany(Onboarding::class, 'template_id');
    }

    /** Mức cụ thể của phạm vi áp dụng: chức danh > phòng > loại lao động > chung. */
    public function specificity(): int
    {
        $scope = $this->scope ?? [];

        return ! empty($scope['position_ids']) ? 3 : (! empty($scope['team_ids']) ? 2 : (! empty($scope['employment_types']) ? 1 : 0));
    }
}
