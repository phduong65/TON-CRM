<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Gom dữ liệu modal "Chi tiết ngày" của trang Xếp ca vào MỘT khối JSON duy nhất thay vì nhúng
 * nguyên mảng vào từng onclick (trước đây mỗi ô bị lặp 3-4 lần qua các view matrix/mobile/table/list,
 * làm HTML phình to và lộ dữ liệu thừa như batch_id, id bản ghi chấm công, phương thức/thiết bị chấm công).
 *
 * Người xem chỉ nhận trường nhạy cảm khi là chính nhân viên đó hoặc có quyền quản lý chấm công/xếp ca.
 */
class ShiftDayCellPresenter
{
    /** @var array<string, array> */
    protected static array $cells = [];

    public static function register(iterable $schedules, bool $isOwnEmployee): string
    {
        $schedules = Collection::make($schedules);
        $user = auth()->user();
        $privileged = $isOwnEmployee || ($user && $user->canAny([
            'view-attendance', 'edit-attendance-logs', 'edit-shift-schedules', 'create-shift-schedules',
        ]));
        $key = $schedules->pluck('id')->implode('-') . ($privileged ? 'p' : 's');

        if (! isset(static::$cells[$key])) {

            static::$cells[$key] = $schedules->map(fn ($s) => static::present($s, $privileged))->values()->all();
        }

        return $key;
    }

    protected static function present($s, bool $privileged): array
    {
        $log = $s->attendanceLog ?? static::orphanLogFor($s);
        $eff = $s->effectiveShift();

        return [
            'id' => $s->id,
            'shift_id' => $s->shift_id,
            'is_flexible' => $s->isFlexible(),
            'shift_name' => $s->shift?->name ?? 'Ca linh hoạt',
            'start_time' => substr($eff?->start_time ?? '', 0, 5),
            'end_time' => substr($eff?->end_time ?? '', 0, 5),
            'is_wfh' => $s->shift ? (bool) $s->shift->isWfh() : (bool) $s->custom_is_wfh,
            'custom_start_time' => $s->custom_start_time ? substr($s->custom_start_time, 0, 5) : null,
            'custom_end_time' => $s->custom_end_time ? substr($s->custom_end_time, 0, 5) : null,
            'custom_break_minutes' => $s->custom_break_minutes,
            'custom_is_overnight' => (bool) $s->custom_is_overnight,
            'custom_is_wfh' => (bool) $s->custom_is_wfh,
            'assignment_type' => $s->assignment_type,
            'note' => $s->note,
            'assigned_by' => $privileged ? $s->assignedBy?->name : null,
            'created_at' => $privileged ? $s->created_at?->format('d/m/Y H:i') : null,
            'attendance' => $log ? array_filter([
                'id' => $privileged ? $log->id : null,
                'check_in_at' => $log->check_in_at?->format('H:i:s'),
                'check_out_at' => $log->check_out_at?->format('H:i:s'),
                'late_minutes' => $log->late_minutes,
                'early_minutes' => $log->early_minutes,
                'check_in_method' => $privileged ? $log->check_in_method : null,
                'check_out_method' => $privileged ? $log->check_out_method : null,
                'device_changed' => $privileged ? $log->deviceChanged() : false,
                'overtime_hours' => (float) $log->overtime_hours,
            ], fn ($v) => $v !== null) : null,
        ];
    }

    /**
     * Bản ghi chấm công "mồ côi" (shift_schedule_id null do ca cũ bị xoá) của ngày này — chỉ dùng
     * khi nhân viên có đúng 1 ca trong ngày. Nếu có nhiều ca, không thể biết bản ghi thuộc ca nào
     * (attendance_logs unique theo employee_id + work_date) nên KHÔNG gán cho ca nào, tránh ca mới
     * xếp thêm bị hiển thị giờ vào/ra của ca khác.
     */
    protected static function orphanLogFor($s): ?\App\Models\AttendanceLog
    {
        $sameDay = \App\Models\ShiftSchedule::where('employee_id', $s->employee_id)
            ->whereDate('work_date', $s->work_date)
            ->where('status', 'scheduled')
            ->count();
        if ($sameDay > 1) {
            return null;
        }

        return \App\Models\AttendanceLog::where('employee_id', $s->employee_id)
            ->whereDate('work_date', $s->work_date)
            ->whereNull('shift_schedule_id')
            ->first();
    }

    /** JSON an toàn để đặt trong <script type="application/json">. */
    public static function toJson(): string
    {
        return json_encode(
            (object) static::$cells,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        );
    }

    public static function flush(): void
    {
        static::$cells = [];
    }
}
