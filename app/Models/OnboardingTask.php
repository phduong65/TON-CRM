<?php

namespace App\Models;

use App\Casts\HrDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnboardingTask extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_date' => HrDate::class, 'done_at' => 'datetime', 'is_required' => 'boolean'];
    }

    public function onboarding(): BelongsTo
    {
        return $this->belongsTo(Onboarding::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }

    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    public function isDone(): bool
    {
        return $this->done_at !== null;
    }

    public function isOverdue(): bool
    {
        return ! $this->isDone() && $this->due_date !== null && $this->due_date->lt(today());
    }

    public function phaseLabel(): string
    {
        return OnboardingTemplateTask::PHASES[$this->phase] ?? $this->phase;
    }

    public function assigneeLabel(): string
    {
        return OnboardingTemplateTask::ASSIGNEE_ROLES[$this->assignee_type] ?? $this->assignee_type;
    }
}
