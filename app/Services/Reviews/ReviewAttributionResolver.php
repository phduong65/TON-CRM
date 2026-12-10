<?php

namespace App\Services\Reviews;

use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\ReviewReasonTeamMapping;
use Illuminate\Support\Carbon;

/**
 * Quy một đánh giá cho người/đội chịu điểm. Không ghi dữ liệu.
 *  - good                      → MỘT người phục vụ (theo thứ tự review_attribution_priority).
 *  - bad + food/drink/ambience/service → team ánh xạ theo (chi nhánh, lý do); người nhận = NV của team đó đang trong ca
 *    (riêng service + review_service_penalty_mode=served_by → MỘT người phục vụ như good).
 *  - bad thiếu lý do           → suy từ tag; vẫn không có → "unspecified" theo review_unassigned_policy.
 *  - no_scan                   → theo review_no_scan_mode.
 * Không xác định được ai → danh sách rỗng (service đặt status = unassigned).
 */
class ReviewAttributionResolver
{
    /** Ân hạn mặc định (phút) quanh giờ ca / sau check-out; chỉnh bằng review_shift_grace_minutes. */
    public const SHIFT_CHECKOUT_GRACE_MINUTES = 30;

    private const TEAM_REASONS = ['food', 'drink', 'ambience'];
    private const TZ = 'Asia/Ho_Chi_Minh';

    public function __construct(private readonly ReviewSettings $settings)
    {
    }

    /** Lý do hiệu lực của review xấu: ưu tiên lý do khách chọn, rồi suy từ tag, cuối cùng "unspecified". */
    public function effectiveReason(?string $reason, array $issueTags): string
    {
        if ($reason !== null && in_array($reason, ['food', 'drink', 'service', 'ambience'], true)) {
            return $reason;
        }

        $map = $this->settings->tagCategoryMap();
        foreach ($issueTags as $tag) {
            $mapped = is_string($tag) ? ($map[$tag] ?? null) : null;
            if (is_string($mapped) && $mapped !== '') {
                return $mapped;
            }
        }

        return 'unspecified';
    }

    /**
     * @param  list<array{employee_code?:string,role?:string}>  $servedBy
     * @return array{recipients: list<array{employee: Employee, team_id: ?int}>, split: bool}
     */
    public function resolve(?Branch $branch, string $sentiment, ?string $reason, array $servedBy, Carbon $occurredAt): array
    {
        $none = ['recipients' => [], 'split' => false];
        if (! $branch) {
            return $none;
        }

        if ($sentiment === 'good') {
            return $this->single($this->servedPerson($branch, $servedBy, false));
        }

        if ($sentiment === 'no_scan') {
            return match ((string) $this->settings->get('review_no_scan_mode', 'none')) {
                'served_by' => $this->single($this->servedPerson($branch, $servedBy, true)),
                'team'      => $this->servedPeopleTeams($branch, $servedBy, $occurredAt),
                default     => $none,
            };
        }

        if ($sentiment !== 'bad') {
            return $none;
        }

        if ($reason === 'service' && (string) $this->settings->get('review_service_penalty_mode', 'team_on_shift') === 'served_by') {
            return $this->single($this->servedPerson($branch, $servedBy, true));
        }

        // Luật mới: food/drink/ambience/service đều quy về NV trong ca của team ánh xạ theo (chi nhánh, lý do).
        if ($reason === 'service' || in_array($reason, self::TEAM_REASONS, true)) {
            return $this->teamOnShift($branch, $reason, $occurredAt);
        }

        // unspecified
        return (string) $this->settings->get('review_unassigned_policy', 'hold') === 'served_by'
            ? $this->single($this->servedPerson($branch, $servedBy, true))
            : $none;
    }

    /** @return array{recipients: list<array{employee: Employee, team_id: ?int}>, split: bool} */
    private function single(?Employee $employee): array
    {
        return [
            'recipients' => $employee ? [['employee' => $employee, 'team_id' => $employee->team_id]] : [],
            'split'      => false,
        ];
    }

    /**
     * NV đầu tiên hợp lệ (active, cùng chi nhánh) theo thứ tự ưu tiên vai trò.
     * PHẠT ($penalty=true): ứng viên ưu tiên cao nhất có mã hợp lệ mà thuộc diện miễn chấm điểm → KHÔNG chuyển sang
     * ứng viên kế tiếp, trả null (review unassigned, chờ quản lý gán). THƯỞNG: bỏ qua người miễn, xét tiếp ứng viên sau.
     */
    private function servedPerson(Branch $branch, array $servedBy, bool $penalty): ?Employee
    {
        foreach ($this->settings->attributionPriority() as $role) {
            foreach ($servedBy as $entry) {
                $code = trim((string) ($entry['employee_code'] ?? ''));
                if ($code === '' || ($entry['role'] ?? null) !== $role) {
                    continue;
                }
                $employee = $this->findEmployee($branch, $code);
                if (! $employee) {
                    continue;
                }
                if ($employee->isExemptFromScoring()) {
                    if ($penalty) {
                        return null;
                    }
                    continue;
                }

                return $employee;
            }
        }

        return null;
    }

    private function findEmployee(Branch $branch, string $code): ?Employee
    {
        $employee = Employee::with('user')
            ->where('code', $code)
            ->where('is_active', true)
            ->where('branch_id', $branch->id)
            ->first();

        return $employee;
    }

    /** @return array{recipients: list<array{employee: Employee, team_id: ?int}>, split: bool} */
    private function teamOnShift(Branch $branch, string $reason, Carbon $at): array
    {
        $mapping = ReviewReasonTeamMapping::where('branch_id', $branch->id)->where('reason_category', $reason)->first();
        $mode = (string) $this->settings->get('review_team_penalty_mode', 'each');
        if (! $mapping || $mode === 'none') {
            return ['recipients' => [], 'split' => false];
        }

        return [
            'recipients' => $this->onShiftMembers($branch, [(int) $mapping->team_id], $at),
            'split'      => $mode === 'split',
        ];
    }

    /** no_scan + mode "team": NV đang trong ca thuộc các team của người phục vụ. */
    private function servedPeopleTeams(Branch $branch, array $servedBy, Carbon $at): array
    {
        $teamIds = [];
        foreach ($servedBy as $entry) {
            $code = trim((string) ($entry['employee_code'] ?? ''));
            if ($code === '') {
                continue;
            }
            $employee = Employee::where('code', $code)->where('branch_id', $branch->id)->first();
            if ($employee?->team_id) {
                $teamIds[] = (int) $employee->team_id;
            }
        }

        return [
            'recipients' => $this->onShiftMembers($branch, array_values(array_unique($teamIds)), $at),
            'split'      => false,
        ];
    }

    /**
     * NV "trong ca" tại thời điểm $at: active, không miễn chấm điểm, có bản ghi chấm công đã check-in cho ca bao phủ $at.
     * Ca xác định qua attendance_logs.shift_schedule_id → shift_schedules (+ shifts) với giờ ca đã tính ca qua đêm;
     * điều kiện: start - grace <= t <= end + grace, check_in_at <= t, và (chưa check-out hoặc check-out >= t - grace).
     * Log không gắn ca: chỉ dùng cửa sổ check-in/check-out. Mỗi NV tối đa MỘT lần (dedup theo employee_id).
     *
     * @return list<array{employee: Employee, team_id: ?int, shift_name: ?string}>
     */
    public function onShiftMembers(Branch $branch, array $teamIds, Carbon $at): array
    {
        if ($teamIds === []) {
            return [];
        }
        $at = $at->copy()->setTimezone(self::TZ);
        $atDb = $at->copy()->setTimezone((string) config('app.timezone'));
        $grace = max(0, (int) $this->settings->get('review_shift_grace_minutes', self::SHIFT_CHECKOUT_GRACE_MINUTES));

        $members = Employee::with('user')
            ->whereIn('team_id', $teamIds)
            ->where('branch_id', $branch->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();
        if ($members->isEmpty()) {
            return [];
        }

        $openHours = min(48, max(1, (int) $this->settings->get('review_unscheduled_open_hours', 12)));

        $logs = AttendanceLog::query()
            ->with(['shiftSchedule.shift'])
            ->whereIn('employee_id', $members->pluck('id'))
            ->whereNotNull('check_in_at')
            ->where('check_in_at', '<=', $atDb)
            ->where('check_in_at', '>=', $atDb->copy()->subDays(2))
            ->orderBy('check_in_at')
            ->get();

        $covering = []; // employee_id => shift_name|null
        foreach ($logs as $log) {
            $window = $this->shiftWindow($log);
            if ($window && ($at->lt($window['start']->copy()->subMinutes($grace)) || $at->gt($window['end']->copy()->addMinutes($grace)))) {
                continue; // ca của log này không bao phủ thời điểm đánh giá (vd. ca sáng khi đánh giá lúc tối)
            }
            if ($log->check_out_at && $log->check_out_at->lt($at->copy()->subMinutes($grace))) {
                continue;
            }
            if (! $window && ! $log->check_out_at && $log->check_in_at->lt($at->copy()->subHours($openHours))) {
                continue; // không gắn ca, chưa check-out: chỉ tính nếu check-in trong N giờ gần nhất
            }
            $name = $window['name'] ?? null;
            if (! array_key_exists($log->employee_id, $covering) || ($covering[$log->employee_id] === null && $name !== null)) {
                $covering[$log->employee_id] = $name; // ưu tiên log có cửa sổ ca (có tên ca)
            }
        }

        $out = [];
        foreach ($members as $member) {
            if (array_key_exists($member->id, $covering) && ! $member->isExemptFromScoring()) {
                $out[] = ['employee' => $member, 'team_id' => $member->team_id, 'shift_name' => $covering[$member->id]];
            }
        }

        return $out;
    }

    /** @return array{start: Carbon, end: Carbon, name: ?string}|null */
    private function shiftWindow(AttendanceLog $log): ?array
    {
        $schedule = $log->shiftSchedule;
        if ($schedule) {
            $start = $schedule->startAt();
            $end = $schedule->endAt();
            if ($start && $end) {
                return ['start' => $start->copy()->setTimezone(self::TZ), 'end' => $end->copy()->setTimezone(self::TZ), 'name' => ($n = $schedule->effectiveShift()?->name) !== null ? mb_substr((string) $n, 0, 100) : null];
            }
        }

        if ($log->shift_start_time && $log->shift_end_time && $log->work_date) {
            $date = $log->work_date->toDateString();
            $start = Carbon::parse($date . ' ' . $log->shift_start_time, self::TZ);
            $end = Carbon::parse($date . ' ' . $log->shift_end_time, self::TZ);
            if ($end->lessThanOrEqualTo($start)) {
                $end->addDay();
            }

            return ['start' => $start, 'end' => $end, 'name' => null];
        }

        return null;
    }
}
