<?php

namespace App\Models;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'code',
        'name',
        'email',
        'phone',
        'position_id',
        'branch_id',
        'team_id',
        'is_active',
        'joined_at',
        'employment_type',
        'is_office',
        'resigned_on',
    ];

    protected function casts(): array
    {
        return [
            'is_active'  => 'boolean',
            'joined_at'  => 'date',
            'resigned_on' => 'date',
            'is_office'  => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Ngày nghỉ việc: tự đặt khi chuyển sang nghỉ (nếu chưa có), xoá khi kích hoạt lại
        static::saving(function (Employee $employee) {
            if (! $employee->exists || ! $employee->isDirty('is_active')) {
                return;
            }
            if (! $employee->is_active) {
                if (empty($employee->resigned_on)) {
                    $employee->resigned_on = today()->toDateString();
                }
            } else {
                $employee->resigned_on = null;
            }
        });

        // Nhân viên chuyển sang nghỉ việc → tự huỷ các ca từ hôm nay trở đi (bỏ qua ca đã có chấm công)
        static::updated(function (Employee $employee) {
            if ($employee->wasChanged('is_active') && !$employee->is_active) {
                $employee->cancelFutureShiftSchedules();
            }
        });
    }

    public function cancelFutureShiftSchedules(): int
    {
        $count = ShiftSchedule::where('employee_id', $this->id)
            ->where('status', 'scheduled')
            ->where('work_date', '>=', now()->toDateString())
            ->whereDoesntHave('attendanceLog')
            ->update(['status' => 'cancelled']);

        if ($count > 0) {
            activity()
                ->performedOn($this)
                ->causedBy(auth()->user())
                ->withProperties(['cancelled_schedules' => $count])
                ->log('cancelled_future_shift_schedules');
        }

        return $count;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hrProfile(): HasOne
    {
        return $this->hasOne(EmployeeProfile::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeeAssignment::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(EmployeeContract::class);
    }

    public function documentWaivers(): HasMany
    {
        return $this->hasMany(EmployeeDocumentWaiver::class);
    }

    public function assetAssignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class);
    }

    public function openAssetAssignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class)->whereNull('returned_on');
    }

    public function onboardings(): HasMany
    {
        return $this->hasMany(Onboarding::class);
    }

    /** Hội nhập đang chạy hoặc đã hoàn tất (không tính đã huỷ). */
    public function activeOnboarding(): HasOne
    {
        return $this->hasOne(Onboarding::class)->whereIn('status', ['active', 'completed'])->latestOfMany();
    }

    public function hrFiles(): HasMany
    {
        return $this->hasMany(EmployeeFile::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(EmployeeScore::class);
    }

    public function penalties(): HasMany
    {
        return $this->hasMany(Penalty::class);
    }

    public function monthlyScores(): HasMany
    {
        return $this->hasMany(MonthlyEmployeeScore::class);
    }

    public function shiftSchedules(): HasMany
    {
        return $this->hasMany(ShiftSchedule::class);
    }

    public function attendanceLogs(): HasMany
    {
        return $this->hasMany(AttendanceLog::class);
    }

    public function attendanceAlerts(): HasMany
    {
        return $this->hasMany(AttendanceAlert::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function timesheetConfirmations(): HasMany
    {
        return $this->hasMany(TimesheetConfirmation::class);
    }

    public function shiftSwapRequestsSent(): HasMany
    {
        return $this->hasMany(ShiftSwapRequest::class, 'requester_employee_id');
    }

    public function shiftSwapRequestsReceived(): HasMany
    {
        return $this->hasMany(ShiftSwapRequest::class, 'target_employee_id');
    }

    public function getTotalScoreAttribute(): int
    {
        return (int) $this->scores()->sum('points');
    }

    public function getMonthlyScore(int $month, int $year): int
    {
        $record = $this->monthlyScores()
            ->where('month', $month)
            ->where('year', $year)
            ->first();
        $default = (int) Setting::getValue('default_score_per_month', 100);
        return $record ? $record->final_score : $default;
    }

    public function getCurrentZone(): string
    {
        $record = $this->monthlyScores()
            ->where('month', now()->month)
            ->where('year', now()->year)
            ->first();
        return $record ? $record->zone : 'green';
    }

    /**
     * Admin / Director tài khoản không thuộc diện chấm điểm kỷ luật nội bộ —
     * không xuất hiện trong bảng xếp hạng, không bị trừ điểm khi bị báo cáo/xử phạt.
     */
    public function isExemptFromScoring(): bool
    {
        return $this->user?->hasRole(['admin', 'director']) ?? false;
    }

    /**
     * Phép năm chỉ áp dụng cho nhân viên chính thức (full_time) và thuộc khối văn phòng.
     */
    public function isEligibleForAnnualLeave(): bool
    {
        return $this->employment_type === 'full_time' && $this->is_office;
    }

    /** Nhân viên part-time luôn được gửi đơn tăng ca; nhân viên chính thức theo cài đặt công ty. */
    public function canSubmitOvertimeRequest(): bool
    {
        return $this->employment_type === 'part_time'
            || Setting::getValue('overtime_full_time_enabled', '0') === '1';
    }
}
