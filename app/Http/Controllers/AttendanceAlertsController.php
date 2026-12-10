<?php

namespace App\Http\Controllers;

use App\Models\AttendanceAlert;
use App\Models\Branch;
use App\Models\Team;
use App\Services\AttendanceAlertService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AttendanceAlertsController extends Controller
{
    public function __construct(protected AttendanceAlertService $alertService)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $branches = Branch::where('is_active', true)->orderBy('name')->get();
        $teams = Team::where('is_active', true)
            ->when($user->hasRole('team_leader') && ! $user->hasAnyRole(['admin', 'director', 'manager']),
                fn ($query) => $query->whereKey($user->employee?->team_id ?? 0))
            ->orderBy('name')->get();

        $query = $this->filteredQuery($request)->with([
            'employee.team',
            'employee.branch',
            'shiftSchedule.shift',
            'shiftSchedule.branch',
            'resolvedBy',
        ]);

        // Bộ lọc trạng thái
        $status = $request->input('status', 'unresolved');
        if ($status === 'unresolved') {
            // Gồm cả 'seen': nhân viên đóng banner không gỡ khoá chấm công, admin vẫn phải xử lý.
            $query->whereIn('status', ['open', 'seen']);
        } elseif ($status !== 'all' && in_array($status, ['open', 'seen', 'resolved', 'excused'])) {
            $query->where('status', $status);
        }

        // Số cảnh báo theo trạng thái cho tab lọc — cùng phạm vi quyền + bộ lọc trên trang,
        // chỉ bỏ điều kiện trạng thái (để tab nào cũng hiển thị đúng số của nó).
        $statusCounts = $this->filteredQuery($request)->reorder()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $unresolvedCount = ($statusCounts['open'] ?? 0) + ($statusCounts['seen'] ?? 0);

        $query->orderByDesc('triggered_at');
        \App\Support\TableSort::apply($query, $request, [
            'employee' => fn ($q, $dir) => $q->orderBy(
                \App\Models\Employee::select('name')->whereColumn('employees.id', 'attendance_alerts.employee_id')->limit(1),
                $dir
            ),
            'shift' => fn ($q, $dir) => $q->orderBy(
                \App\Models\ShiftSchedule::select('work_date')->whereColumn('shift_schedules.id', 'attendance_alerts.shift_schedule_id')->limit(1),
                $dir
            ),
            'alert' => 'attendance_alerts.triggered_at',
            'status' => 'attendance_alerts.status',
        ]);

        $alerts = $query->paginate(25)->withQueryString();

        return view('attendance-alerts.index', compact(
            'alerts',
            'branches',
            'teams',
            'status',
            'statusCounts',
            'unresolvedCount'
        ));
    }

    /**
     * Query cảnh báo theo phạm vi quyền (chi nhánh/bộ phận) và các bộ lọc trên trang — KHÔNG gồm bộ lọc
     * trạng thái. Dùng chung cho danh sách và "Miễn tất cả" để hai nơi luôn cùng một tập bản ghi.
     */
    private function filteredQuery(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        // Chỉ cảnh báo của ca có chấm công dở dang (đã có log) — ca không chấm công lần nào bị bỏ qua.
        $query = $this->scopedQuery()->whereHas('shiftSchedule.attendanceLog');

        if ($request->filled('branch_id')) {
            $query->whereHas('employee', fn($eq) => $eq->where('branch_id', $request->branch_id));
        }
        if ($request->filled('team_id')) {
            $query->whereHas('employee', fn($eq) => $eq->where('team_id', $request->team_id));
        }
        if ($request->filled('alert_type') && in_array($request->alert_type, ['missing_check_in', 'missing_check_out'])) {
            $query->where('alert_type', $request->alert_type);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('triggered_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('triggered_at', '<=', $request->date_to);
        }
        if ($request->filled('search')) {
            $kw = $request->search;
            $query->whereHas('employee', function ($eq) use ($kw) {
                $eq->where('name', 'like', "%{$kw}%")
                    ->orWhere('code', 'like', "%{$kw}%");
            });
        }

        return $query;
    }

    private function scopedQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return AttendanceAlert::forViewer(auth()->user());
    }

    /**
     * Miễn tất cả cảnh báo chưa xử lý (open/seen) khớp bộ lọc hiện tại — mở khoá chấm công hàng loạt.
     */
    public function excuseAll(Request $request)
    {
        $request->validate(['resolution_note' => 'required|string|max:500']);

        $count = $this->filteredQuery($request)
            ->whereIn('status', ['open', 'seen'])
            ->update([
                'status'          => 'excused',
                'resolved_by'     => auth()->id(),
                'resolved_at'     => now(),
                'resolution_note' => $request->resolution_note,
            ]);

        activity()->causedBy(auth()->user())
            ->inLog('attendance_alert')
            ->withProperties(['note' => $request->resolution_note, 'count' => $count])
            ->log("Miễn tất cả cảnh báo chấm công ({$count} cảnh báo)");

        return back()->with('success', "Đã miễn {$count} cảnh báo.");
    }

    /**
     * Miễn cảnh báo thiếu chấm công cho nhân viên.
     */
    public function excuse(Request $request, AttendanceAlert $attendanceAlert)
    {
        $request->validate([
            'resolution_note' => 'required|string|max:500',
        ]);

        $attendanceAlert = $this->scopedQuery()
            ->whereKey($attendanceAlert->getKey())
            ->whereIn('status', ['open', 'seen'])
            ->firstOrFail();

        $attendanceAlert->excuse(auth()->id(), $request->resolution_note);

        activity()->causedBy(auth()->user())
            ->performedOn($attendanceAlert)
            ->inLog('attendance_alert')
            ->withProperties(['note' => $request->resolution_note])
            ->log("Miễn cảnh báo chấm công: {$attendanceAlert->alertTypeLabel()} cho {$attendanceAlert->employee?->name}");

        return back()->with('success', 'Đã miễn cảnh báo thành công!');
    }

    /**
     * Nhân viên đóng banner / đánh dấu đã xem cảnh báo.
     */
    public function dismiss(Request $request, AttendanceAlert $attendanceAlert)
    {
        $employee = auth()->user()->employee;
        abort_if(!$employee || $attendanceAlert->employee_id !== $employee->id, 403);

        $attendanceAlert->markSeen();

        return response()->json(['success' => true]);
    }

    /**
     * Nhân viên đóng tất cả cảnh báo đang mở trong phiên đăng nhập.
     */
    public function dismissAll(Request $request)
    {
        $employee = auth()->user()->employee;
        if (!$employee) {
            return response()->json(['success' => false, 'message' => 'No employee profile'], 400);
        }

        $this->alertService->dismissAlertsForEmployee($employee->id);

        return response()->json(['success' => true]);
    }

    /**
     * Lấy danh sách cảnh báo của chính nhân viên đang đăng nhập (dành cho popup/banner).
     */
    public function myAlerts(Request $request)
    {
        $employee = auth()->user()->employee;
        if (!$employee) {
            return response()->json(['alerts' => [], 'total_count' => 0]);
        }

        $result = $this->alertService->getPendingAlertsForEmployee($employee->id);

        $formattedAlerts = $result['alerts']->map(function ($a) {
            $eff = $a->shiftSchedule?->effectiveShift();
            $timeStr = $eff ? (substr($eff->start_time, 0, 5) . ' – ' . substr($eff->end_time, 0, 5)) : '';

            return [
                'id'          => $a->id,
                'alert_type'  => $a->alert_type,
                'type_label'  => $a->alertTypeLabel(),
                'status'      => $a->status,
                'work_date'   => $a->shiftSchedule?->work_date?->format('d/m/Y'),
                'shift_name'  => $a->shiftSchedule?->shift?->name ?? 'Ca linh hoạt',
                'time_range'  => $timeStr,
                'branch_name' => $a->shiftSchedule?->branch?->name ?? '',
            ];
        });

        return response()->json([
            'alerts'                  => $formattedAlerts,
            'total_count'             => $result['total_count'],
            'missing_check_in_count'  => $result['missing_check_in_count'],
            'missing_check_out_count' => $result['missing_check_out_count'],
            'has_unseen'              => $result['has_unseen'],
            'locked'                  => ($lockMessage = $this->alertService->lockMessage($employee->id)) !== null,
            'lock_message'            => $lockMessage,
        ]);
    }
}
