<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePenaltyRequest;
use App\Http\Requests\UpdatePenaltyRequest;
use App\Models\Employee;
use App\Models\EmployeeScore;
use App\Models\MonthlyEmployeeScore;
use App\Models\Penalty;
use App\Models\PenaltyMember;
use App\Models\Violation;
use App\Services\AttachmentService;
use App\Services\NotificationService;
use App\Support\Concerns\PreventsDuplicateSubmission;
use App\Support\TableSort;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PenaltiesController extends Controller
{
    use PreventsDuplicateSubmission;

    public function index(Request $request)
    {
        $query = Penalty::with(['employee.team', 'employee.branch', 'employee.user', 'violation.regulation', 'approver', 'members.employee', 'attachments', 'appeals' => fn($q) => $q->where('status', 'pending')]);

        // Nhân viên chỉ thấy phiếu phạt của chính mình; người có quyền duyệt thấy tất cả
        if (!auth()->user()->can('approve-penalties')) {
            $employee = auth()->user()->employee;
            if ($employee) {
                $query->where(function ($q) use ($employee) {
                    $q->where('employee_id', $employee->id)
                      ->orWhereHas('members', fn($m) => $m->where('employee_id', $employee->id));
                });
            } else {
                $query->whereRaw('0 = 1');
            }
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->whereHas('employee', fn($eq) => $eq->where('name', 'like', "%$s%")->orWhere('code', 'like', "%$s%"))
                  ->orWhere('code', 'like', "%$s%");
            });
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        // Số phiếu theo trạng thái cho tab lọc — cùng phạm vi quyền + tìm kiếm + khoảng ngày,
        // chỉ bỏ điều kiện trạng thái (để tab nào cũng hiển thị đúng số của nó).
        $statusCounts = (clone $query)->reorder()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        TableSort::apply($query, $request, [
            'code' => 'penalties.code',
            'employee' => fn($q, $d) => $q->orderBy(\App\Models\Employee::select('name')->whereColumn('employees.id', 'penalties.employee_id')->limit(1), $d),
            'violation' => fn($q, $d) => $q->orderBy(Violation::select('name')->whereColumn('violations.id', 'penalties.violation_id')->limit(1), $d),
            'points' => 'penalties.total_points_deducted',
            'created_at' => 'penalties.created_at',
            'status' => 'penalties.status',
        ], 'created_at', 'desc');

        $penalties = $query->paginate(15)->withQueryString();

        $violations = Violation::with('regulation')
            ->selectableManually() // loại vi phạm hệ thống của tích hợp đánh giá khách
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $regulations = \App\Models\Regulation::where('is_active', true)
            ->orderBy('name')
            ->get();

        $employees = Employee::where('is_active', true)
            ->with(['branch', 'team'])
            ->orderBy('name')
            ->get();

        $branches = \App\Models\Branch::where('is_active', true)->orderBy('name')->get();

        $teams = \App\Models\Team::with(['employees' => fn($q) => $q->where('is_active', true)->orderBy('name'), 'branch'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        // JS maps: regulation_id → violations[]
        $regulationViolationsMap = $violations->groupBy(fn($v) => $v->regulation_id ?? 0)
            ->map(fn($vios) => $vios->map(fn($v) => [
                'id'       => $v->id,
                'name'     => $v->name,
                'points'   => $v->points_deducted,
                'money'    => (float) $v->money_deducted,
                'type'     => $v->penalty_type,
                'severity' => $v->severity,
            ])->values());

        // JS map: team_id → employees[]
        $teamEmployeesMap = $teams->mapWithKeys(fn($t) => [
            $t->id => $t->employees->map(fn($e) => [
                'id'   => $e->id,
                'code' => $e->code,
                'name' => $e->name,
            ])->values(),
        ]);

        // Flat map violation_id → defaults (used by edit modal)
        $violationDefaults = $violations->mapWithKeys(fn($v) => [
            $v->id => [
                'points'   => $v->points_deducted,
                'money'    => (float) $v->money_deducted,
                'type'     => $v->penalty_type,
                'severity' => $v->severity,
            ],
        ]);

        return view('penalties.index', compact(
            'penalties', 'statusCounts', 'violations', 'regulations', 'employees', 'branches', 'teams',
            'regulationViolationsMap', 'teamEmployeesMap', 'violationDefaults'
        ));
    }

    public function store(StorePenaltyRequest $request, AttachmentService $attachments)
    {
        // Chặn double-submit (double-click / gửi lại khi mạng chậm) tạo trùng 2 phiếu giống hệt.
        $duplicate = $this->findJustSubmitted(Penalty::class, [
            'employee_id' => $request->employee_id, 'violation_id' => $request->violation_id,
            'total_points_deducted' => $request->points_deducted,
        ]);
        if ($duplicate) {
            return redirect()->route('penalties.show', $duplicate)->with('success', 'Tạo phiếu phạt thành công!');
        }

        $code = Penalty::nextCode();

        $penalty = Penalty::create([
            'code'                  => $code,
            'created_by'            => auth()->id(),
            'employee_id'           => $request->employee_id,
            'violation_id'          => $request->violation_id,
            'description'           => $request->description,
            'status'                => 'pending',
            'total_points_deducted' => $request->points_deducted,
            'total_money_deducted'  => $request->money_deducted ?? 0,
        ]);

        if ($request->filled('members')) {
            foreach ($request->members as $m) {
                if (!empty($m['employee_id'])) {
                    PenaltyMember::create([
                        'penalty_id'      => $penalty->id,
                        'employee_id'     => $m['employee_id'],
                        'points_deducted' => $m['points_deducted'] ?? $request->points_deducted,
                        'money_deducted'  => $m['money_deducted'] ?? 0,
                        'note'            => $m['note'] ?? null,
                    ]);
                }
            }
        }

        if ($request->hasFile('attachments')) {
            $attachments->storeForPenalty($request->file('attachments'), $penalty->id);
        }

        $penalty->loadMissing(['violation', 'employee']);
        $membersCount = collect($request->members ?? [])->filter(fn($m) => !empty($m['employee_id']))->count();
        activity()->causedBy(auth()->user())
            ->performedOn($penalty)
            ->inLog('penalty')
            ->withProperties([
                'code'            => $penalty->code,
                'employee_name'   => $penalty->employee?->name,
                'employee_code'   => $penalty->employee?->code,
                'violation'       => $penalty->violation?->name,
                'points_deducted' => $penalty->total_points_deducted,
                'money_deducted'  => (float) $penalty->total_money_deducted,
                'members_count'   => $membersCount,
            ])
            ->log('Tạo phiếu phạt ' . $penalty->code
                . ' — Vi phạm: ' . ($penalty->violation?->name ?? '—')
                . ' — NV: ' . ($penalty->employee?->name ?? '—'));

        app(NotificationService::class)->notifyPenaltyCreated($penalty);

        return redirect()->route('penalties.show', $penalty)
            ->with('success', 'Tạo phiếu phạt thành công!');
    }

    public function show(Penalty $penalty)
    {
        $this->authorizeEmployeeView($penalty);
        $penalty->load([
            'employee.team', 'employee.branch', 'employee.user',
            'violation.regulation', 'creator', 'approver', 'revoker',
            'members.employee.team', 'members.employee.user', 'attachments',
            'appeals' => fn($q) => $q->with(['appellant', 'reviewer'])->latest(),
        ]);

        // Lịch sử xử lý: các hành động đã ghi audit log trên chính phiếu này (tạo/sửa/duyệt/từ chối/thu hồi)
        $history = \Spatie\Activitylog\Models\Activity::query()
            ->where('subject_type', $penalty->getMorphClass())
            ->where('subject_id', $penalty->id)
            ->with('causer')
            ->latest()
            ->limit(30)
            ->get();

        return view('penalties.show', compact('penalty', 'history'));
    }

    public function detailJson(Penalty $penalty)
    {
        $this->authorizeEmployeeView($penalty);
        $penalty->load(['employee.branch', 'violation.regulation', 'approver', 'members.employee', 'attachments']);
        $user = auth()->user();

        return response()->json([
            'id'                    => $penalty->id,
            'code'                  => $penalty->code ?? '#' . $penalty->id,
            'status'                => $penalty->status,
            'status_label'          => match ($penalty->status) {
                'pending'  => 'Chờ duyệt',
                'approved' => 'Đã duyệt',
                'rejected' => 'Từ chối',
                'revoked'  => 'Đã thu hồi',
                default    => $penalty->status,
            },
            'employee'              => [
                'id'     => $penalty->employee?->id,
                'name'   => $penalty->employee?->name,
                'code'   => $penalty->employee?->code,
                'branch' => $penalty->employee?->branch?->name,
            ],
            'violation'             => [
                'name'       => $penalty->violation?->name,
                'regulation' => $penalty->violation?->regulation?->name,
            ],
            'total_points_deducted' => $penalty->total_points_deducted,
            'total_money_deducted'  => (float) $penalty->total_money_deducted,
            'description'           => $penalty->description,
            'rejected_reason'       => $penalty->rejected_reason,
            'approved_at'           => $penalty->approved_at?->format('d/m/Y H:i'),
            'approver'              => $penalty->approver?->name,
            'created_at'            => $penalty->created_at->format('d/m/Y H:i'),
            'members'               => $penalty->members->map(fn($m) => [
                'employee_name'   => $m->employee?->name,
                'employee_code'   => $m->employee?->code,
                'points_deducted' => $m->points_deducted,
                'money_deducted'  => (float) $m->money_deducted,
                'note'            => $m->note,
            ]),
            'can_approve'           => $user->can('approve-penalties'),
            'can_edit'              => $user->can('create-penalties'),
            'violation_id'          => $penalty->violation_id,
            'regulation_id'         => $penalty->violation?->regulation_id,
            'employee_id'           => $penalty->employee_id,
            'members_raw'           => $penalty->members->map(fn($m) => [
                'employee_id'     => $m->employee_id,
                'points_deducted' => $m->points_deducted,
            ]),
            'attachments'           => $penalty->attachments->map(fn($a) => [
                'url'      => $a->url,
                'type'     => $a->type,
                'filename' => $a->filename,
                'size'     => $a->formatted_size,
                'path'     => $a->path,
                'id'       => $a->id,
            ]),
        ]);
    }

    public function update(UpdatePenaltyRequest $request, Penalty $penalty, AttachmentService $attachments)
    {
        abort_if($penalty->status !== 'pending', 403, 'Không thể chỉnh sửa phiếu phạt đã xử lý.');

        $penalty->update([
            'employee_id'           => $request->employee_id,
            'violation_id'          => $request->violation_id,
            'description'           => $request->description,
            'total_points_deducted' => $request->points_deducted,
            'total_money_deducted'  => $request->money_deducted ?? 0,
        ]);

        // Sync additional members: delete all, re-insert from request
        $penalty->members()->delete();
        if ($request->filled('members')) {
            foreach ($request->members as $m) {
                if (!empty($m['employee_id'])) {
                    PenaltyMember::create([
                        'penalty_id'      => $penalty->id,
                        'employee_id'     => $m['employee_id'],
                        'points_deducted' => $m['points_deducted'] ?? $request->points_deducted,
                        'money_deducted'  => $m['money_deducted'] ?? 0,
                        'note'            => $m['note'] ?? null,
                    ]);
                }
            }
        }

        // Delete removed attachments
        if ($request->filled('delete_attachment_ids')) {
            foreach ($request->delete_attachment_ids as $attId) {
                $attachments->deleteAttachment((int) $attId);
            }
        }

        // Upload new attachments
        if ($request->hasFile('attachments')) {
            $attachments->storeForPenalty($request->file('attachments'), $penalty->id);
        }

        $penalty->refresh()->loadMissing(['violation', 'employee']);
        $membersCount = $penalty->members()->count();
        activity()->causedBy(auth()->user())
            ->performedOn($penalty)
            ->inLog('penalty')
            ->withProperties([
                'code'            => $penalty->code,
                'employee_name'   => $penalty->employee?->name,
                'employee_code'   => $penalty->employee?->code,
                'violation'       => $penalty->violation?->name,
                'points_deducted' => $penalty->total_points_deducted,
                'money_deducted'  => (float) $penalty->total_money_deducted,
                'members_count'   => $membersCount,
            ])
            ->log('Cập nhật phiếu phạt ' . $penalty->code
                . ' — NV: ' . ($penalty->employee?->name ?? '—')
                . ' — Vi phạm: ' . ($penalty->violation?->name ?? '—'));

        return back()->with('success', 'Cập nhật phiếu phạt thành công!');
    }

    public function destroy(Penalty $penalty, AttachmentService $attachments)
    {
        $penaltyId = $penalty->id;

        DB::transaction(function () use ($penaltyId) {
            // Mọi quyết định dựa trên status ĐÃ KHOÁ (không dùng status đọc trước khoá) để tránh hoàn trùng/bỏ sót
            $penalty = Penalty::lockForUpdate()->findOrFail($penaltyId);
            $status  = $penalty->status;

            // Phiếu đã xử lý (duyệt/từ chối/thu hồi) chỉ người có quyền delete-processed-penalties (admin) mới xoá được
            abort_if(
                $status !== 'pending' && ! auth()->user()->can('delete-processed-penalties'),
                403,
                'Không thể xóa phiếu phạt đã xử lý.'
            );

            $penalty->load(['violation', 'employee', 'members']);

            activity()->causedBy(auth()->user())
                ->performedOn($penalty)
                ->inLog('penalty')
                ->withProperties([
                    'code'          => $penalty->code,
                    'employee_name' => $penalty->employee?->name,
                    'employee_code' => $penalty->employee?->code,
                    'violation'     => $penalty->violation?->name,
                    'points'        => $penalty->total_points_deducted,
                ])
                ->log('Xóa phiếu phạt ' . $penalty->code
                    . ' — NV: ' . ($penalty->employee?->name ?? '—')
                    . ' — Vi phạm: ' . ($penalty->violation?->name ?? '—'));

            if ($status !== 'pending') {
                // Phiếu đang 'approved' còn đang trừ điểm → hoàn lại điểm tháng như khi thu hồi.
                // 'revoked' đã hoàn rồi; 'rejected' chưa từng trừ.
                if ($status === 'approved' && $penalty->approved_at) {
                    $month = $penalty->approved_at->month;
                    $year  = $penalty->approved_at->year;
                    if ($penalty->total_points_deducted > 0) {
                        MonthlyEmployeeScore::refundFor($penalty->employee_id, $penalty->total_points_deducted, $month, $year);
                    }
                    // members vừa nạp sau khoá; bỏ qua người đã được hoàn riêng qua khiếu nại
                    foreach ($penalty->members as $member) {
                        if ($member->points_deducted > 0 && ! $member->refunded_at) {
                            MonthlyEmployeeScore::refundFor($member->employee_id, $member->points_deducted, $month, $year);
                        }
                    }
                }

                // Xoá các dòng lịch sử điểm trỏ tới phiếu (trừ điểm + hoàn điểm) để không còn bản ghi mồ côi
                EmployeeScore::where('reference_type', Penalty::class)->where('reference_id', $penalty->id)->delete();
            }

            $penalty->delete(); // cascade deletes attachment records
        });

        $attachments->deleteForPenalty($penaltyId);

        return redirect()->route('penalties.index')
            ->with('success', 'Đã xóa phiếu phạt!');
    }

    public function approve(Penalty $penalty)
    {
        $this->approvePenalty($penalty);

        return back()->with('success', 'Đã duyệt xử phạt!');
    }

    /**
     * Duyệt hàng loạt các phiếu đã chọn. Mỗi phiếu đi qua đúng approvePenalty() như duyệt lẻ
     * (khoá hàng, trừ điểm, audit log, thông báo); phiếu không còn chờ duyệt được bỏ qua và báo lại.
     */
    public function bulkApprove(Request $request)
    {
        $validated = $request->validate([
            'ids'   => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'distinct'],
        ]);

        $penalties = Penalty::whereIn('id', $validated['ids'])->get();
        $ok = 0;
        $skipped = 0;

        foreach ($penalties as $penalty) {
            if ($penalty->status !== 'pending') {
                $skipped++;
                continue;
            }
            try {
                $this->approvePenalty($penalty);
                $ok++;
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                $skipped++; // đã bị duyệt/từ chối bởi người khác giữa chừng
            } catch (\Throwable $e) {
                report($e);
                $skipped++;
            }
        }

        $response = back();
        if ($ok > 0) {
            $response->with('success', "Đã duyệt $ok phiếu phạt.");
        }
        if ($skipped > 0) {
            $response->with('error', "Bỏ qua $skipped phiếu (không ở trạng thái chờ duyệt hoặc lỗi).");
        }

        return $response;
    }

    private function approvePenalty(Penalty $penalty): void
    {
        DB::transaction(function () use ($penalty) {
            // Re-fetch with row lock to prevent concurrent double-approval
            $penalty = Penalty::lockForUpdate()->findOrFail($penalty->id);
            abort_if($penalty->status !== 'pending', 403, 'Phiếu phạt không ở trạng thái chờ duyệt.');

            $penalty->update([
                'status'      => 'approved',
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ]);

            if ($penalty->total_points_deducted > 0) {
                EmployeeScore::create([
                    'employee_id'    => $penalty->employee_id,
                    'points'         => -$penalty->total_points_deducted,
                    'reason'         => 'Xử phạt: ' . ($penalty->violation?->name ?? 'Vi phạm'),
                    'type'           => 'penalty',
                    'reference_type' => Penalty::class,
                    'reference_id'   => $penalty->id,
                ]);
                $this->applyMonthlyDeduction($penalty->employee_id, $penalty->total_points_deducted);
            }

            foreach ($penalty->members as $member) {
                if ($member->points_deducted > 0) {
                    EmployeeScore::create([
                        'employee_id'    => $member->employee_id,
                        'points'         => -$member->points_deducted,
                        'reason'         => 'Xử phạt liên đới: ' . ($penalty->violation?->name ?? 'Vi phạm'),
                        'type'           => 'penalty',
                        'reference_type' => Penalty::class,
                        'reference_id'   => $penalty->id,
                    ]);
                    $this->applyMonthlyDeduction($member->employee_id, $member->points_deducted);
                }
            }
        });

        $penalty->loadMissing(['violation', 'employee']);
        activity()->causedBy(auth()->user())
            ->performedOn($penalty)
            ->inLog('penalty')
            ->withProperties([
                'code'            => $penalty->code,
                'employee_name'   => $penalty->employee?->name,
                'employee_code'   => $penalty->employee?->code,
                'violation'       => $penalty->violation?->name,
                'points_deducted' => $penalty->total_points_deducted,
                'money_deducted'  => (float) $penalty->total_money_deducted,
                'approved_by'     => auth()->user()->name,
            ])
            ->log('Duyệt phiếu phạt ' . $penalty->code
                . ' — Trừ ' . $penalty->total_points_deducted . ' điểm'
                . ' — NV: ' . ($penalty->employee?->name ?? '—'));

        app(NotificationService::class)->notifyPenaltyApproved($penalty);
    }

    private function applyMonthlyDeduction(int $employeeId, int $points): void
    {
        MonthlyEmployeeScore::ensureExists($employeeId, now()->month, now()->year)->deduct($points);
    }

    public function revoke(Request $request, Penalty $penalty)
    {
        abort_if($penalty->status !== 'approved', 403, 'Chỉ có thể thu hồi phiếu phạt đã duyệt.');

        $request->validate(['revoked_reason' => 'required|string|max:500']);

        $closedAppeals = collect();

        DB::transaction(function () use ($request, $penalty, &$closedAppeals) {
            $refundedMemberIds = [];
            $penalty = Penalty::lockForUpdate()->findOrFail($penalty->id);
            abort_if($penalty->status !== 'approved', 403, 'Chỉ có thể thu hồi phiếu phạt đã duyệt.');

            $penalty->update([
                'status'         => 'revoked',
                'revoked_by'     => auth()->id(),
                'revoked_at'     => now(),
                'revoked_reason' => $request->revoked_reason,
            ]);

            $approvedMonth = $penalty->approved_at->month;
            $approvedYear  = $penalty->approved_at->year;

            // Refund main employee
            if ($penalty->total_points_deducted > 0) {
                EmployeeScore::create([
                    'employee_id'    => $penalty->employee_id,
                    'points'         => $penalty->total_points_deducted,
                    'reason'         => 'Thu hồi xử phạt: ' . ($penalty->violation?->name ?? 'Vi phạm') . ' (' . $penalty->code . ')',
                    'type'           => 'adjustment',
                    'reference_type' => Penalty::class,
                    'reference_id'   => $penalty->id,
                ]);
                MonthlyEmployeeScore::refundFor($penalty->employee_id, $penalty->total_points_deducted, $approvedMonth, $approvedYear);
            }

            // Refund additional members
            foreach ($penalty->members as $member) {
                if ($member->points_deducted > 0 && ! $member->refunded_at) { // đã hoàn riêng qua khiếu nại thì bỏ qua
                    EmployeeScore::create([
                        'employee_id'    => $member->employee_id,
                        'points'         => $member->points_deducted,
                        'reason'         => 'Thu hồi xử phạt liên đới: ' . ($penalty->violation?->name ?? 'Vi phạm') . ' (' . $penalty->code . ')',
                        'type'           => 'adjustment',
                        'reference_type' => Penalty::class,
                        'reference_id'   => $penalty->id,
                    ]);
                    MonthlyEmployeeScore::refundFor($member->employee_id, $member->points_deducted, $approvedMonth, $approvedYear);
                    $member->update(['refunded_at' => now()]);
                    $refundedMemberIds[] = $member->id;
                }
            }

            // Phiếu đã thu hồi -> đóng các khiếu nại đang chờ của phiếu này (cùng transaction)
            $closedAppeals = \App\Models\Appeal::closePendingForPenalty(
                $penalty->id,
                'Hệ thống tự đóng: phiếu phạt đã được thu hồi (' . $request->revoked_reason . ').',
                null,
                $refundedMemberIds
            );
        });

        foreach ($closedAppeals as $closed) {
            try {
                app(NotificationService::class)->notifyAppealResolved($closed);
            } catch (\Throwable $e) {
                \Log::error('Appeal notification failed', ['error' => $e->getMessage()]);
            }
        }

        $penalty->loadMissing(['violation', 'employee']);
        activity()->causedBy(auth()->user())
            ->performedOn($penalty)
            ->inLog('penalty')
            ->withProperties([
                'code'            => $penalty->code,
                'employee_name'   => $penalty->employee?->name,
                'employee_code'   => $penalty->employee?->code,
                'violation'       => $penalty->violation?->name,
                'points_refunded' => $penalty->total_points_deducted,
                'revoked_by'      => auth()->user()->name,
                'reason'          => $request->revoked_reason,
            ])
            ->log('Thu hồi phiếu phạt ' . $penalty->code
                . ' — Hoàn ' . $penalty->total_points_deducted . ' điểm'
                . ' — NV: ' . ($penalty->employee?->name ?? '—'));

        return back()->with('success', 'Đã thu hồi phiếu phạt và hoàn điểm!');
    }

    // Nhân viên chỉ được xem phiếu phạt của mình hoặc khi mình là thành viên liên đới
    private function authorizeEmployeeView(Penalty $penalty): void
    {
        if (auth()->user()->can('approve-penalties')) {
            return;
        }

        $employee = auth()->user()->employee;
        if (!$employee) {
            abort(403);
        }

        $canView = $penalty->employee_id === $employee->id
            || $penalty->members()->where('employee_id', $employee->id)->exists();

        abort_unless($canView, 403);
    }

    public function reject(Request $request, Penalty $penalty)
    {
        abort_if($penalty->status !== 'pending', 403, 'Phiếu phạt không ở trạng thái chờ duyệt.');

        $request->validate(['rejected_reason' => 'required|string|max:500']);

        $penalty->update([
            'status'          => 'rejected',
            'rejected_reason' => $request->rejected_reason,
        ]);

        $penalty->loadMissing(['violation', 'employee']);
        activity()->causedBy(auth()->user())
            ->performedOn($penalty)
            ->inLog('penalty')
            ->withProperties([
                'code'          => $penalty->code,
                'employee_name' => $penalty->employee?->name,
                'employee_code' => $penalty->employee?->code,
                'violation'     => $penalty->violation?->name,
                'reason'        => $request->rejected_reason,
            ])
            ->log('Từ chối phiếu phạt ' . $penalty->code
                . ' — NV: ' . ($penalty->employee?->name ?? '—')
                . ' — Lý do: ' . \Illuminate\Support\Str::limit($request->rejected_reason, 60));

        app(NotificationService::class)->notifyPenaltyRejected($penalty, $request->rejected_reason);

        return back()->with('success', 'Đã từ chối xử phạt!');
    }
}
