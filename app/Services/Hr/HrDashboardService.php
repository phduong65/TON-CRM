<?php

namespace App\Services\Hr;

use App\Models\Branch;
use App\Models\EmployeeProfile;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\Hr\Inbox\HrInboxService;
use App\Services\Hr\Inbox\HrTask;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Dữ liệu Bảng điều hành nhân sự. Số query cố định, không phụ thuộc số nhân viên.
 */
class HrDashboardService
{
    public const RANGES = [7, 30, 45];

    public const EVENT_GROUPS = ['overdue', 'contract', 'leave', 'birthday', 'docs'];

    public function __construct(
        private readonly HrAccess $access,
        private readonly DocumentComplianceService $compliance,
        private readonly HrInboxService $inbox,
        private readonly \App\Services\Hr\Payroll\PayrollSummaryService $payroll,
    ) {}

    /** @return array<string, mixed> */
    public function build(User $user, ?string $month = null, ?int $branchId = null, int $range = 30, ?string $group = null): array
    {
        $today = CarbonImmutable::today();
        $monthStart = $this->parseMonth($month, $today);
        $monthEnd = $monthStart->addMonth();
        $range = in_array($range, self::RANGES, true) ? $range : 30;
        $allBranches = $user->can('manage-hr-all-branches');
        $branchId = $allBranches ? $branchId : null;

        $scope = fn (): Builder => $this->access->employees($user)->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId));

        $tasks = $this->tasks($user, $branchId);
        $urgent = $tasks->filter(fn ($i) => $i['task']->severity === 'urgent');

        $kpis = $this->kpis($scope(), $monthStart, $monthEnd);
        $kpis['docs'] = $this->compliance->summary($scope()->where('is_active', true));

        return [
            'today' => $today,
            'month' => $monthStart,
            'prevMonth' => $monthStart->subMonth()->format('Y-m'),
            'nextMonth' => $monthStart->addMonth()->format('Y-m'),
            'branchId' => $branchId,
            'branches' => $allBranches ? Branch::orderBy('name')->get(['id', 'name']) : collect(),
            'range' => $range,
            'greeting' => $this->greeting((int) now()->format('G')),
            'kpis' => $kpis,
            'events' => $this->events($tasks, $range, $today, $group),
            'calendar' => $this->calendar($scope(), $monthStart, $monthEnd),
            'payroll' => $user->can('view-hr-payroll-summary') ? $this->payroll->lastMonths($user, $branchId, 3) : null,
            'urgent' => $urgent->values(),
            'urgentTotal' => $urgent->count(),
        ];
    }

    private function parseMonth(?string $month, CarbonImmutable $today): CarbonImmutable
    {
        if ($month && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month, $m)) {
            return CarbonImmutable::create((int) $m[1], (int) $m[2], 1)->startOfDay();
        }

        return $today->startOfMonth();
    }

    public function greeting(int $hour): string
    {
        return match (true) {
            $hour < 11 => 'Chào buổi sáng',
            $hour < 14 => 'Chào buổi trưa',
            $hour < 18 => 'Chào buổi chiều',
            default => 'Chào buổi tối',
        };
    }

    /** Việc chưa xử lý (đã sắp theo mức độ), giới hạn theo chi nhánh nếu có. */
    private function tasks(User $user, ?int $branchId): Collection
    {
        $items = $this->inbox->tasks($user, ['status' => 'open', 'sort' => 'severity']);
        if ($branchId) {
            $items = $items->filter(fn ($i) => $i['task']->branchId === null || $i['task']->branchId === $branchId)->values();
        }

        return $items;
    }

    /** @return array{active: int, joined: int, resigned: int, probation: int} */
    private function kpis(Builder $scope, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $row = $scope->selectRaw(
            'SUM(CASE WHEN is_active = ? THEN 1 ELSE 0 END) as active_count, '
            .'SUM(CASE WHEN joined_at >= ? AND joined_at < ? THEN 1 ELSE 0 END) as joined_count, '
            .'SUM(CASE WHEN resigned_on >= ? AND resigned_on < ? THEN 1 ELSE 0 END) as resigned_count, '
            .'SUM(CASE WHEN is_active = ? AND employment_type = ? THEN 1 ELSE 0 END) as probation_count',
            [true, $start->toDateString(), $end->toDateString(), $start->toDateString(), $end->toDateString(), true, 'probation']
        )->first();

        return [
            'active' => (int) $row?->active_count,
            'joined' => (int) $row?->joined_count,
            'resigned' => (int) $row?->resigned_count,
            'probation' => (int) $row?->probation_count,
        ];
    }

    /**
     * Sự kiện cần chú ý trong khoảng $range ngày tới: số đếm theo nhóm + danh sách chi tiết theo mốc hạn.
     *
     * @return array{groups: array<int, array<string, mixed>>, total: int, buckets: array<int, array<string, mixed>>, more: int, group: ?string}
     */
    private function events(Collection $tasks, int $range, CarbonImmutable $today, ?string $group = null): array
    {
        $group = in_array($group, self::EVENT_GROUPS, true) ? $group : null;
        $categories = collect($this->inbox->providers())->map(fn ($p) => $p->category());
        $counts = array_fill_keys(self::EVENT_GROUPS, 0);
        $rows = [];

        foreach ($tasks as $item) {
            /** @var HrTask $t */
            $t = $item['task'];
            $days = $t->daysLeft($today);
            if ($days === null || $days > $range) {
                continue;
            }
            $category = $categories[$t->type] ?? null;
            $key = match (true) {
                $days < 0 => 'overdue',
                $t->type === 'birthday' => 'birthday',
                $category === 'contract' => 'contract',
                $category === 'leave' => 'leave',
                $category === 'profile' => 'docs',
                default => null,
            };
            if ($key === null) {
                continue;
            }
            $counts[$key]++;
            if ($group === null || $group === $key) {
                $rows[] = ['task' => $t, 'days' => $days, 'group' => $key];
            }
        }
        usort($rows, fn ($a, $b) => [$a['days'], $a['task']->key] <=> [$b['days'], $b['task']->key]);

        $bucketDefs = [
            ['key' => 'overdue', 'label' => 'Quá hạn', 'min' => PHP_INT_MIN, 'max' => -1, 'tone' => 'red'],
            ['key' => 'week', 'label' => 'Trong 7 ngày', 'min' => 0, 'max' => 7, 'tone' => 'amber'],
        ];
        if ($range > 7) {
            $bucketDefs[] = ['key' => 'later', 'label' => '8–'.$range.' ngày', 'min' => 8, 'max' => $range, 'tone' => 'slate'];
        }
        $buckets = [];
        foreach ($bucketDefs as $def) {
            $all = array_values(array_filter($rows, fn ($r) => $r['days'] >= $def['min'] && $r['days'] <= $def['max']));
            if (! $all) {
                continue;
            }
            $buckets[] = $def + ['count' => count($all), 'items' => $all];
        }

        $groups = [
            ['key' => 'overdue', 'label' => 'Quá hạn', 'icon' => 'bi-exclamation-octagon', 'tone' => 'red', 'query' => ['due' => 'overdue']],
            ['key' => 'contract', 'label' => 'Hợp đồng', 'icon' => 'bi-file-earmark-text', 'tone' => 'amber', 'query' => ['category' => 'contract']],
            ['key' => 'leave', 'label' => 'Đơn nghỉ', 'icon' => 'bi-calendar-x', 'tone' => 'blue', 'query' => ['category' => 'leave']],
            ['key' => 'birthday', 'label' => 'Sinh nhật', 'icon' => 'bi-gift', 'tone' => 'pink', 'query' => ['type' => 'birthday']],
            ['key' => 'docs', 'label' => 'Hồ sơ', 'icon' => 'bi-folder2', 'tone' => 'slate', 'query' => ['category' => 'profile']],
        ];
        foreach ($groups as &$g) {
            $g['count'] = $counts[$g['key']];
        }
        unset($g);

        return [
            'groups' => $groups,
            'total' => array_sum($counts),
            'buckets' => $buckets,
            'more' => 0,
            'group' => $group,
        ];
    }

    /**
     * Lịch đi làm trong tháng: mỗi ngày kèm lễ, lượt muộn, giờ OT, người nghỉ phép, sinh nhật.
     *
     * @return array{days: array<int, array<string, mixed>>, stats: array<string, mixed>, offset: int}
     */
    private function calendar(Builder $scope, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $from = $start->toDateString();
        $to = $end->toDateString();
        $ids = (clone $scope)->select('employees.id')->toBase();
        $activeIds = (clone $scope)->where('is_active', true)->select('employees.id')->toBase();

        $logs = DB::table('attendance_logs')->whereIn('employee_id', $ids)
            ->where('work_date', '>=', $from)->where('work_date', '<', $to)
            ->selectRaw('work_date, COUNT(*) as total, SUM(CASE WHEN late_minutes > ? THEN 1 ELSE 0 END) as late_count, SUM(overtime_hours) as ot_hours', [0])
            ->groupBy('work_date')->get();
        $byDate = [];
        foreach ($logs as $row) {
            $d = substr((string) $row->work_date, 0, 10);
            $byDate[$d]['total'] = ($byDate[$d]['total'] ?? 0) + (int) $row->total;
            $byDate[$d]['late'] = ($byDate[$d]['late'] ?? 0) + (int) $row->late_count;
            $byDate[$d]['ot'] = ($byDate[$d]['ot'] ?? 0) + (float) $row->ot_hours;
        }

        $holidays = Holiday::query()->where('is_active', true)->where('date', '>=', $from)->where('date', '<', $to)->get(['date', 'name'])
            ->mapWithKeys(fn ($h) => [$h->date->format('Y-m-d') => $h->name]);

        $leaves = LeaveRequest::query()->where('status', 'approved')
            ->whereIn('employee_id', $activeIds)
            ->where('date_from', '<', $to)->where('date_to', '>=', $from)
            ->get(['employee_id', 'date_from', 'date_to']);
        $leaveByDate = [];
        foreach ($leaves as $l) {
            $a = CarbonImmutable::parse($l->date_from)->startOfDay()->max($start);
            $b = CarbonImmutable::parse($l->date_to)->startOfDay()->min($end->subDay());
            for ($d = $a; $d->lte($b); $d = $d->addDay()) {
                $leaveByDate[$d->toDateString()][$l->employee_id] = true;
            }
        }

        $birthdays = EmployeeProfile::query()->whereIn('employee_id', $activeIds)
            ->whereNotNull('date_of_birth')->whereMonth('date_of_birth', $start->month)
            ->with('employee:id,name')->get(['employee_id', 'date_of_birth']);
        $birthdayByDay = [];
        foreach ($birthdays as $p) {
            $birthdayByDay[(int) $p->date_of_birth->day][] = $p->employee?->name;
        }

        $days = [];
        $totals = ['logs' => 0, 'late' => 0, 'ot' => 0.0, 'leave' => 0];
        for ($i = 1; $i <= $start->daysInMonth; $i++) {
            $date = $start->setDay($i);
            $key = $date->toDateString();
            $row = [
                'day' => $i,
                'date' => $key,
                'weekend' => $date->isWeekend(),
                'holiday' => $holidays[$key] ?? null,
                'late' => $byDate[$key]['late'] ?? 0,
                'ot' => round($byDate[$key]['ot'] ?? 0, 2),
                'leave' => count($leaveByDate[$key] ?? []),
                'birthdays' => array_values(array_filter($birthdayByDay[$i] ?? [])),
            ];
            $totals['logs'] += $byDate[$key]['total'] ?? 0;
            $totals['late'] += $row['late'];
            $totals['ot'] += $row['ot'];
            $totals['leave'] += $row['leave'];
            $days[] = $row;
        }

        return [
            'days' => $days,
            'offset' => $start->dayOfWeekIso - 1,
            'stats' => [
                'logs' => $totals['logs'],
                'on_time' => $totals['logs'] - $totals['late'],
                'on_time_percent' => $totals['logs'] > 0 ? (int) round(($totals['logs'] - $totals['late']) * 100 / $totals['logs']) : null,
                'late' => $totals['late'],
                'ot' => round($totals['ot'], 2),
                'leave' => $totals['leave'],
            ],
        ];
    }
}
