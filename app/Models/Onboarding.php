<?php

namespace App\Models;

use App\Casts\HrDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Onboarding extends Model
{
    public const STATUSES = ['active' => 'Đang hội nhập', 'completed' => 'Đã hoàn tất', 'cancelled' => 'Đã huỷ'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['start_date' => HrDate::class, 'completed_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(OnboardingTemplate::class, 'template_id')->withTrashed();
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(OnboardingTask::class)->orderBy('sort_order')->orderBy('id');
    }

    public function hrOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hr_owner_user_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_user_id');
    }

    public function itOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'it_owner_user_id');
    }

    public function buddy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'buddy_employee_id')->withTrashed();
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function progressPercent(): int
    {
        return $this->total_tasks > 0 ? (int) round($this->done_tasks / $this->total_tasks * 100) : 0;
    }
}
