<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnboardingTemplateTask extends Model
{
    public const PHASES = [
        'pre_boarding' => 'Trước ngày đi làm',
        'day_one' => 'Ngày đầu tiên',
        'week_one' => 'Tuần đầu tiên',
        'probation' => 'Trong thời gian thử việc',
        'probation_end' => 'Kết thúc thử việc',
        'official' => 'Chính thức',
    ];

    public const ASSIGNEE_ROLES = [
        'hr' => 'Hành chính nhân sự',
        'manager' => 'Trưởng bộ phận',
        'buddy' => 'Người đồng hành',
        'it' => 'Phụ trách thiết bị, tài khoản',
        'self' => 'Chính người mới',
    ];

    public const DUE_ANCHORS = [
        'start' => 'Ngày đi làm',
        'probation_end' => 'Ngày kết thúc thử việc',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_required' => 'boolean', 'due_offset_days' => 'integer'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(OnboardingTemplate::class, 'template_id')->withTrashed();
    }

    /** Route được phép làm nút hành động của việc (route => nhãn nút). */
    public static function actionRoutes(): array
    {
        return config('onboarding.action_routes', []);
    }
}
