<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEmployeeRequest;
use App\Http\Requests\UpdateEmployeeRequest;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\MonthlyEmployeeScore;
use App\Models\Position;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use App\Support\TableSort;
use App\Services\AnnualLeaveService;
use App\Services\Hr\Accounts\StaffAccountService;
use App\Services\Hr\HrAccess;
use App\Services\Hr\PersonnelProfileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class EmployeesController extends Controller
{
    public function index(Request $request)
    {
        $access = app(HrAccess::class);
        $query = $access->employees($request->user())->with(['branch', 'team', 'position', 'user', 'hrProfile'])
            ->orderByDesc('is_active')
            ->orderByDesc('updated_at');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn ($q) => $q->where('name', 'like', "%$s%")->orWhere('code', 'like', "%$s%")->orWhere('email', 'like', "%$s%"));
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }

        if ($request->filled('team_id')) {
            $query->where('team_id', $request->team_id);
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === '1');
        }

        $summary = (clone $query)->reorder()->selectRaw(
            'COUNT(*) as total, SUM(CASE WHEN is_active = ? THEN 1 ELSE 0 END) as active, SUM(CASE WHEN is_active = ? THEN 1 ELSE 0 END) as inactive, COUNT(DISTINCT team_id) as teams, COUNT(DISTINCT branch_id) as branches, SUM(CASE WHEN is_active = ? AND employment_type = ? THEN 1 ELSE 0 END) as full_time, SUM(CASE WHEN is_active = ? AND employment_type = ? THEN 1 ELSE 0 END) as part_time, SUM(CASE WHEN is_active = ? AND employment_type = ? THEN 1 ELSE 0 END) as probation',
            [true, false, true, 'full_time', true, 'part_time', true, 'probation']
        )->first();

        // Mặc định chỉ hiển thị nhân viên đang làm; bộ lọc vẫn cho phép tra cứu hồ sơ cũ.
        if (! $request->has('status')) {
            $query->where('is_active', true);
        }

        $sub = fn (string $model, string $fk) => fn ($q, $dir) => $q->orderBy($model::query()->select('name')->whereColumn((new $model)->getTable().'.id', 'employees.'.$fk)->limit(1), $dir);
        TableSort::apply($query, $request, [
            'code' => 'employees.code',
            'name' => 'employees.name',
            'email' => 'employees.email',
            'branch' => $sub(Branch::class, 'branch_id'),
            'team' => $sub(Team::class, 'team_id'),
            'position' => $sub(Position::class, 'position_id'),
            'status' => 'employees.is_active',
            'score' => fn ($q, $dir) => $q->orderBy(\App\Models\EmployeeScore::query()->selectRaw('COALESCE(SUM(points), 0)')->whereColumn('employee_scores.employee_id', 'employees.id'), $dir),
        ]);
        $employees = $query->paginate(15)->withQueryString();
        $branches = $request->user()->can('manage-hr-all-branches') ? Branch::orderBy('name')->get() : Branch::whereKey($request->user()->employee?->branch_id)->get();
        $teams = Team::whereIn('branch_id', $branches->pluck('id'))->orderBy('name')->get();
        $positions = Position::where('is_active', true)->orderBy('name')->get();
        if ($request->user()->can('view-sensitive-employee-data') && $request->user()->canAny(['edit-employees', 'edit-hr-profiles'])) {
            activity()->causedBy($request->user())->log('viewed_hr_profile_edit_forms');
        }
        $requiredFields = array_intersect(explode(',', (string) Setting::getValue('hr_required_profile_fields', 'date_of_birth,address,emergency_phone')), ['date_of_birth', 'address', 'emergency_phone', 'emergency_name']);

        return view('employees.index', compact('employees', 'branches', 'teams', 'positions', 'requiredFields', 'summary'));
    }

    public function store(StoreEmployeeRequest $request)
    {
        abort_unless($request->user()->can('manage-hr-all-branches') || ($request->user()->can('view-hr-team') && (int) $request->user()->employee?->branch_id === (int) $request->branch_id), 403);
        if (! Team::whereKey($request->team_id)->where('branch_id', $request->branch_id)->exists()) {
            throw ValidationException::withMessages(['team_id' => 'Đội nhóm phải thuộc chi nhánh được chọn.']);
        }
        $plainPassword = Str::random(10);

        $defaultPoints = (int) Setting::getValue('default_points', 100);

        $employee = DB::transaction(function () use ($request, $plainPassword, $defaultPoints) {
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => $plainPassword,
            ]);

            if (Role::where('name', 'staff')->exists()) {
                $user->assignRole('staff');
            }

            $employee = Employee::create(array_merge(
                array_intersect_key($request->validated(), array_flip(PersonnelProfileService::EMPLOYEE_FIELDS)),
                ['user_id' => $user->id]
            ));

            app(PersonnelProfileService::class)->saveProfile($employee, $request->validated());

            $employee->scores()->create([
                'points' => $defaultPoints,
                'reason' => 'Điểm khởi điểm',
                'type' => 'adjustment',
            ]);

            return $employee;
        });

        // Tự bắt đầu hội nhập (chỉ khi mẫu khớp bật auto_start). Lỗi ở đây không được làm hỏng việc tạo nhân viên.
        try {
            app(\App\Services\Hr\Onboarding\OnboardingService::class)->autoStart($employee, $request->user());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Tự bắt đầu hội nhập thất bại', ['employee_id' => $employee->id, 'error' => $e->getMessage()]);
        }

        $employee->loadMissing(['branch', 'team', 'position']);
        activity()
            ->performedOn($employee)
            ->causedBy(auth()->user())
            ->inLog('employee')
            ->withProperties([
                'code' => $employee->code,
                'name' => $employee->name,
                'email' => $employee->email,
                'position' => $employee->position?->name,
                'branch' => $employee->branch?->name,
                'team' => $employee->team?->name,
            ])
            ->log('Tạo nhân viên '.$employee->name.' ('.$employee->code.')');

        return redirect()->route('employees.show', $employee)
            ->with('new_account', [
                'name' => $employee->name,
                'code' => $employee->code,
                'email' => $employee->email,
                'password' => $plainPassword,
            ]);
    }

    public function show(Request $request, Employee $employee)
    {
        $user = auth()->user();
        $access = app(HrAccess::class);
        $access->employee($user, $employee);
        $canSensitive = $access->sensitive($user, $employee);
        $revealSensitive = $canSensitive && $request->boolean('reveal_sensitive');
        $tab = $request->query('tab', 'information');
        abort_unless(in_array($tab, ['information', 'contracts', 'files', 'attendance', 'performance'], true), 404);
        // Người không vào được khu vực Nhân sự (access-hr) chỉ xem các tab nhạy cảm của CHÍNH MÌNH.
        if (in_array($tab, ['contracts', 'files', 'attendance'], true)) {
            abort_unless((int) $employee->user_id === (int) $user->id || $user->can('access-hr'), 403);
        }
        if ($tab === 'contracts') {
            abort_unless($user->can('view-employee-contracts'), 403);
        }
        if ($tab === 'files') {
            abort_unless($canSensitive, 403);
        }
        if ($revealSensitive) {
            activity()->performedOn($employee)->causedBy($user)->log('viewed_sensitive_hr_profile');
        }
        $employee->load(['hrProfile', 'user', 'assignments.branch', 'assignments.team', 'assignments.position']);
        $documentChecklist = null;
        if ($canSensitive) {
            $employee->load('hrFiles');
            if ($tab === 'files') {
                $documentChecklist = app(\App\Services\Hr\DocumentComplianceService::class)->forEmployee($employee);
            }
        }
        if ($tab === 'contracts') {
            $employee->load('contracts');
        }
        $attendanceLogs = $tab === 'attendance' ? $employee->attendanceLogs()->with('shiftSchedule.shift')->orderByDesc('work_date') : null;
        if ($attendanceLogs) {
            TableSort::apply($attendanceLogs, $request, [
                'work_date' => 'attendance_logs.work_date',
                'shift' => fn ($q, $dir) => $q->orderBy(\App\Models\ShiftSchedule::query()->select('shifts.name')->join('shifts', 'shifts.id', '=', 'shift_schedules.shift_id')->whereColumn('shift_schedules.id', 'attendance_logs.shift_schedule_id')->limit(1), $dir),
                'check_in_at' => 'attendance_logs.check_in_at',
                'check_out_at' => 'attendance_logs.check_out_at',
                'late_minutes' => 'attendance_logs.late_minutes',
                'early_minutes' => 'attendance_logs.early_minutes',
            ], null, 'asc', 'attendance_logs.id');
            $attendanceLogs = $attendanceLogs->paginate(20)->withQueryString();
        }
        $canViewSensitive = $user->can('view-sensitive-employee-data') || $user->hasRole(['admin', 'manager', 'director'])
            || $user->employee?->id === $employee->id;

        $employee->load(['branch', 'team', 'position']);
        $annualLeave = null;
        $performanceStats = null;
        if ($canViewSensitive) {
            $employee->load(['scores' => fn ($q) => $q->latest(), 'penalties' => function ($q) {
                $q->with('violation')->latest();
            }]);

            $defaultScore = (int) Setting::getValue('default_score_per_month', 100);
            $totalScore = (int) $employee->total_score;
            $zone = MonthlyEmployeeScore::computeZone($totalScore);

            $penalties = $employee->penalties;
            $totalPenaltiesCount = $penalties->count();
            $pendingPenaltiesCount = $penalties->where('status', 'pending')->count();
            $pendingPoints = (int) $penalties->where('status', 'pending')->sum('total_points_deducted');
            $approvedPoints = (int) $penalties->where('status', 'approved')->sum('total_points_deducted');

            // Top violation patterns
            $violationPatterns = $penalties->groupBy(fn ($p) => $p->violation?->name ?? 'Lỗi khác')
                ->map(fn ($grp, $name) => [
                    'name' => $name,
                    'count' => $grp->count(),
                    'points' => (int) $grp->sum('total_points_deducted'),
                ])
                ->sortByDesc('count')
                ->take(3)
                ->values();

            // Total rewarded points (points > 0 and not initial 100)
            $rewardedPoints = (int) $employee->scores
                ->where('points', '>', 0)
                ->filter(fn ($sc) => ! str_contains(mb_strtolower($sc->reason ?? ''), 'khởi tạo') && $sc->points !== 100)
                ->sum('points');

            // Total deducted points from scores
            $deductedPoints = (int) abs($employee->scores->where('points', '<', 0)->sum('points'));

            // Calculate monthly trend vs previous month or net changes
            $now = now();
            $prevMonth = $now->copy()->subMonth();
            $prevRecord = MonthlyEmployeeScore::where('employee_id', $employee->id)
                ->where('month', $prevMonth->month)
                ->where('year', $prevMonth->year)
                ->first();

            if ($prevRecord && $prevRecord->final_score > 0) {
                $trendDelta = $totalScore - (int) $prevRecord->final_score;
            } else {
                $thisMonthNet = (int) $employee->scores
                    ->filter(function ($sc) use ($now) {
                        return $sc->created_at->month === $now->month
                            && $sc->created_at->year === $now->year
                            && ! str_contains(mb_strtolower($sc->reason ?? ''), 'khởi tạo')
                            && $sc->points !== 100;
                    })
                    ->sum('points');
                $trendDelta = $thisMonthNet;
            }
            $trendLabel = ($trendDelta > 0 ? "+{$trendDelta}" : "{$trendDelta}").' tháng này';

            $performanceStats = [
                'default_score' => $defaultScore,
                'total_score' => $totalScore,
                'score_percent' => $defaultScore > 0 ? min(100, max(0, round(($totalScore / $defaultScore) * 100))) : 0,
                'zone' => $zone,
                'zone_label' => MonthlyEmployeeScore::zoneLabel($zone),
                'zone_badge' => MonthlyEmployeeScore::zoneBadgeClass($zone),
                'monthly_trend_delta' => $trendDelta,
                'monthly_trend_label' => $trendLabel,
                'total_penalties_count' => $totalPenaltiesCount,
                'pending_penalties_count' => $pendingPenaltiesCount,
                'pending_points' => $pendingPoints,
                'approved_points' => $approvedPoints,
                'rewarded_points' => $rewardedPoints,
                'deducted_points' => $deductedPoints,
                'total_penalties_deducted' => $approvedPoints,
                'violation_patterns' => $violationPatterns,
            ];

            if ($employee->isEligibleForAnnualLeave()) {
                $annualLeaveService = app(AnnualLeaveService::class);
                $year = (int) now()->year;
                $annualLeave = [
                    'year' => $year,
                    'entitled' => $annualLeaveService->entitledDays($employee, $year),
                    'used' => $annualLeaveService->usedDays($employee, $year),
                    'remaining' => $annualLeaveService->remainingDays($employee, $year),
                ];
            }
        }

        return view('employees.show', compact('employee', 'canViewSensitive', 'annualLeave', 'performanceStats', 'canSensitive', 'revealSensitive', 'tab', 'attendanceLogs', 'documentChecklist'));
    }

    public function update(UpdateEmployeeRequest $request, Employee $employee)
    {
        app(PersonnelProfileService::class)->update($employee, $request->validated(), $request->user());

        return redirect()->route('employees.index')->with('success', 'Đã cập nhật Hồ sơ Nhân Sự.');
    }

    public function destroy(Employee $employee, Request $request)
    {
        app(HrAccess::class)->employee($request->user(), $employee);
        $employee->loadMissing(['branch', 'user']);

        if ($request->input('_delete_type') === 'permanent') {
            DB::transaction(function () use ($employee) {
                $user = $employee->user;
                activity()
                    ->performedOn($employee)
                    ->causedBy(auth()->user())
                    ->inLog('employee')
                    ->withProperties([
                        'code' => $employee->code,
                        'name' => $employee->name,
                        'branch' => $employee->branch?->name,
                    ])
                    ->log('Xóa nhân viên '.$employee->name.' ('.$employee->code.')');

                $employee->delete();
                if ($user) {
                    app(StaffAccountService::class)->revokeSessions($user);
                    $user->delete();
                }
            });

            return redirect()->route('employees.index')
                ->with('success', 'Nhân viên đã được xóa khỏi hệ thống!');
        }

        // Default: mark as resigned
        activity()
            ->performedOn($employee)
            ->causedBy(auth()->user())
            ->inLog('employee')
            ->withProperties([
                'code' => $employee->code,
                'name' => $employee->name,
                'branch' => $employee->branch?->name,
            ])
            ->log('Đánh dấu nghỉ việc nhân viên '.$employee->name.' ('.$employee->code.')');

        $employee->update(['is_active' => false]);
        if ($employee->user) {
            $employee->user->update(['status' => 'inactive']);
            app(StaffAccountService::class)->revokeSessions($employee->user);
        }

        return redirect()->route('employees.index')
            ->with('success', 'Nhân viên đã được đánh dấu nghỉ việc!');
    }

    public function penalties(Employee $employee)
    {
        $user = auth()->user();
        app(HrAccess::class)->employee($user, $employee);
        $isOwnProfile = $user->employee?->id === $employee->id;
        $isPrivileged = $user->hasRole(['admin', 'manager', 'director']);

        if (! $isOwnProfile && ! $isPrivileged) {
            abort(403, 'Bạn không có quyền xem lịch sử vi phạm của nhân viên khác.');
        }

        $penalties = $employee->penalties()
            ->with(['violation', 'approver'])
            ->orderBy('penalties.created_at', 'desc');

        TableSort::apply($penalties, request(), [
            'code' => 'penalties.code',
            'violation' => fn ($q, $dir) => $q->orderBy(\App\Models\Violation::query()->select('name')->whereColumn('violations.id', 'penalties.violation_id')->limit(1), $dir),
            'description' => 'penalties.description',
            'points' => 'penalties.total_points_deducted',
            'status' => 'penalties.status',
            'created_at' => 'penalties.created_at',
        ], null, 'asc', 'penalties.id');
        $penalties = $penalties->paginate(15)->withQueryString();

        return view('employees.penalties', compact('employee', 'penalties'));
    }
}
