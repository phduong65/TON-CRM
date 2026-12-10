<?php

namespace App\Http\Controllers;

use App\Models\Appeal;
use App\Models\EmployeeScore;
use App\Models\MonthlyEmployeeScore;
use App\Models\Penalty;
use App\Models\PenaltyMember;
use Illuminate\Http\Request;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AppealsController extends Controller
{
    public function index(Request $request)
    {
        $query = Appeal::with(['penalty.employee.branch', 'penalty.employee.team', 'penalty.employee.user', 'penalty.violation', 'penalty.approver', 'member.employee.team', 'member.employee.branch', 'member.employee.user', 'appellant', 'reviewer'])
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'accepted' THEN 1 WHEN 'rejected' THEN 2 ELSE 3 END")
            ->orderBy('created_at', 'desc');

        // Chỉ người duyệt khiếu nại thấy tất cả; người khiếu nại / người bị phạt chỉ thấy khiếu nại liên quan đến mình
        if (!auth()->user()->can('review-appeals')) {
            $userId   = auth()->id();
            $employee = auth()->user()->employee;

            $query->where(function ($q) use ($userId, $employee) {
                $q->where('appellant_id', $userId);

                if ($employee) {
                    $q->orWhereHas('penalty', fn($p) =>
                        $p->where('employee_id', $employee->id)
                          ->orWhereHas('members', fn($m) => $m->where('employee_id', $employee->id))
                    );
                }
            });
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->whereHas('penalty', fn($pq) => $pq->where('code', 'like', "%$s%"))
                  ->orWhereHas('penalty.employee', fn($eq) => $eq->where('name', 'like', "%$s%"));
            });
        }

        // Số khiếu nại theo trạng thái cho tab lọc — cùng phạm vi quyền + tìm kiếm, chưa lọc trạng thái
        $statusCounts = (clone $query)->reorder()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $appeals = $query->paginate(15)->withQueryString();

        // Phiếu của CHÍNH người dùng đủ điều kiện khiếu nại (cho modal "Tạo khiếu nại")
        $eligiblePenalties = collect();
        $prefillPenaltyId  = null;

        if (auth()->user()->can('create-appeals')) {
            $eligiblePenalties = $this->eligiblePenaltiesFor(auth()->id());

            if ($request->filled('penalty')) {
                $requested = (int) $request->query('penalty');
                if ($eligiblePenalties->contains('id', $requested)) {
                    $prefillPenaltyId = $requested;
                } elseif ($this->isOwnApprovedButExpired($requested)) {
                    session()->now('error', $this->expiredMessage());
                } else {
                    // Thông báo chung: không phân biệt "không tồn tại" / "của người khác" để không lộ phiếu
                    session()->now('error', self::NOT_ELIGIBLE_MESSAGE);
                }
            }
        }

        return view('appeals.index', compact('appeals', 'statusCounts', 'eligiblePenalties', 'prefillPenaltyId'));
    }

    private const NOT_ELIGIBLE_MESSAGE = 'Phiếu phạt không hợp lệ hoặc không thể khiếu nại (chỉ phiếu đã duyệt của bạn và chưa có khiếu nại đang chờ).';

    /**
     * Phiếu user có thể khiếu nại: approved, còn hạn, user là NV chính hoặc thành viên liên đới (chưa được hoàn riêng),
     * và CHÍNH user đó chưa có khiếu nại pending trên phiếu. Mỗi phiếu kèm `members` đã lọc theo user (để biết vai trò/điểm).
     */
    private function eligiblePenaltiesFor(int $userId)
    {
        $ownsEmployee = fn($e) => $e->where('user_id', $userId);

        return Penalty::with([
                'violation', 'employee',
                'members' => fn($m) => $m->whereNull('refunded_at')->whereHas('employee', $ownsEmployee),
            ])
            ->where('status', 'approved')
            ->where('approved_at', '>=', now()->subHours(Appeal::windowHours()))
            ->where(function ($q) use ($userId, $ownsEmployee) {
                $q->whereHas('employee', $ownsEmployee)
                  ->orWhereHas('members', fn($m) => $m->whereNull('refunded_at')->whereHas('employee', $ownsEmployee));
            })
            ->whereDoesntHave('appeals', fn($q) => $q->where('status', 'pending')->where('appellant_id', $userId))
            ->orderByDesc('approved_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get();
    }

    /**
     * Vai trò của user trên phiếu: ['main', null] (NV chính), ['member', PenaltyMember] (liên đới), hoặc null (người ngoài).
     * Thành viên đã refunded_at vẫn trả về vai trò (để báo lý do riêng), việc chặn nằm ở createAppeal().
     */
    private function appealRole(Penalty $penalty, int $userId): ?array
    {
        $penalty->loadMissing(['employee', 'members.employee']);

        if ($penalty->employee?->user_id === $userId) {
            return ['main', null];
        }

        $member = $penalty->members->first(fn($m) => $m->employee?->user_id === $userId);

        return $member ? ['member', $member] : null;
    }

    private function expiredMessage(): string
    {
        return 'Phiếu phạt đã quá ' . Appeal::windowHours() . ' giờ kể từ khi được duyệt nên không thể khiếu nại.';
    }

    /** Phiếu approved của chính user nhưng đã quá hạn (chỉ để chọn thông báo; không lộ phiếu người khác). */
    private function isOwnApprovedButExpired(int $penaltyId): bool
    {
        $p = Penalty::with('employee')->find($penaltyId);

        return $p && $p->status === 'approved' && $this->appealRole($p, auth()->id()) !== null && ! Appeal::isWithinWindow($p);
    }

    /** Route mới: POST /appeals (chọn phiếu trong modal ở trang /appeals). */
    public function storeFromList(Request $request)
    {
        $data = $request->validate([
            'penalty_id' => 'required|integer',
            'reason'     => 'required|string|max:1000',
        ]);

        $penalty = Penalty::find($data['penalty_id']);

        // Phiếu không tồn tại hoặc không liên quan tới user -> cùng một thông báo, không lộ thông tin
        if (! $penalty || $this->appealRole($penalty, auth()->id()) === null) {
            return back()->withInput()->withErrors(['penalty_id' => self::NOT_ELIGIBLE_MESSAGE]);
        }

        $error = $this->createAppeal($penalty, $data['reason']);
        if ($error) {
            return back()->withInput()->withErrors(['penalty_id' => $error]);
        }

        return redirect()->route('appeals.index')
            ->with('success', 'Đã gửi khiếu nại thành công. Vui lòng chờ kết quả xét duyệt.');
    }

    /** Route cũ: POST /penalties/{penalty}/appeal (nút trên trang phiếu phạt). */
    public function store(Request $request, Penalty $penalty)
    {
        abort_unless(
            $this->appealRole($penalty, auth()->id()) !== null,
            403,
            'Chỉ nhân viên bị phạt (hoặc liên đới) mới có thể gửi khiếu nại.'
        );

        $request->validate(['reason' => 'required|string|max:1000']);

        $error = $this->createAppeal($penalty, $request->reason);
        if ($error) {
            return back()->withErrors(['reason' => $error]);
        }

        return back()->with('success', 'Đã gửi khiếu nại thành công. Vui lòng chờ kết quả xét duyệt.');
    }

    /** Trả về thông báo lỗi (string) nếu bị chặn, null nếu tạo thành công. */
    private function createAppeal(Penalty $penalty, string $reason): ?string
    {
        $appeal = DB::transaction(function () use ($penalty, $reason) {
            // Khoá phiếu rồi mới kiểm tra: hai request song song không thể cùng tạo khiếu nại pending
            $locked = Penalty::lockForUpdate()->find($penalty->id);

            if (! $locked || $locked->status !== 'approved') {
                return 'Chỉ có thể khiếu nại phiếu phạt đã được duyệt (và chưa bị thu hồi).';
            }

            $role = $this->appealRole($locked, auth()->id());
            if ($role === null) {
                return self::NOT_ELIGIBLE_MESSAGE;
            }
            [$kind, $member] = $role;
            if ($kind === 'member') {
                // Đọc lại refunded_at trong lock: điểm đã được hoàn riêng thì không khiếu nại lại
                $member = PenaltyMember::lockForUpdate()->find($member->id);
                if (! $member || $member->refunded_at) {
                    return 'Điểm liên đới của bạn trong phiếu này đã được hoàn, không thể khiếu nại lại.';
                }
            }
            if (! Appeal::isWithinWindow($locked)) {
                return $this->expiredMessage();
            }
            if (Appeal::where('penalty_id', $locked->id)->where('appellant_id', auth()->id())->where('status', 'pending')->exists()) {
                return 'Phiếu phạt này đang có khiếu nại chờ xét duyệt.';
            }

            return Appeal::create([
                'penalty_id'        => $locked->id,
                'penalty_member_id' => $kind === 'member' ? $member->id : null,
                'appellant_id' => auth()->id(),
                'reason'       => $reason,
                'status'       => 'pending',
            ]);
        });

        if (is_string($appeal)) {
            return $appeal;
        }

        activity()->causedBy(auth()->user())
            ->performedOn($appeal)
            ->inLog('appeal')
            ->withProperties(['penalty_code' => $penalty->code])
            ->log('Gửi khiếu nại phiếu phạt ' . $penalty->code);

        $this->notifySafely(fn() => app(NotificationService::class)->notifyAppealCreated($appeal));

        return null;
    }

    public function accept(Request $request, Appeal $appeal)
    {
        $closedOthers = collect();
        $memberOnly   = false;

        DB::transaction(function () use ($appeal, &$closedOthers, &$memberOnly) {
            // Thứ tự khoá thống nhất với revoke(): phiếu trước, khiếu nại sau
            $penalty = Penalty::with('members')->lockForUpdate()->findOrFail($appeal->penalty_id);
            $locked  = Appeal::lockForUpdate()->findOrFail($appeal->id);

            abort_if($locked->status !== 'pending', 403, 'Khiếu nại này đã được xử lý.');
            abort_if($penalty->status !== 'approved', 403, 'Phiếu phạt không còn ở trạng thái đã duyệt.');

            $approvedAt    = $penalty->approved_at ?? $penalty->created_at ?? now();
            $approvedMonth = $approvedAt->month;
            $approvedYear  = $approvedAt->year;

            // Khiếu nại của thành viên liên đới: chỉ hoàn riêng họ, KHÔNG thu hồi phiếu
            if ($locked->penalty_member_id) {
                $memberOnly = true;
                $member = PenaltyMember::lockForUpdate()->find($locked->penalty_member_id);
                abort_if(! $member || (int) $member->penalty_id !== (int) $penalty->id, 403, 'Thành viên liên đới không hợp lệ.');
                abort_if($member->refunded_at !== null, 403, 'Điểm của thành viên này đã được hoàn trước đó.');

                $this->refundMember($member, $penalty, $approvedMonth, $approvedYear);

                $locked->update([
                    'status'        => 'accepted',
                    'reviewer_id'   => auth()->id(),
                    'reviewed_at'   => now(),
                    'reviewer_note' => 'Chấp nhận khiếu nại — hoàn điểm liên đới cho người khiếu nại (phiếu phạt giữ nguyên).',
                ]);

                return;
            }

            // Khiếu nại không gắn thành viên chỉ hợp lệ nếu người khiếu nại chính là NV chính của phiếu
            // (tránh coi khiếu nại liên đới bị mất liên kết thành viên là khiếu nại chính)
            $penalty->loadMissing('employee');
            abort_if(
                $penalty->employee?->user_id === null || (int) $penalty->employee->user_id !== (int) $locked->appellant_id,
                403,
                'Khiếu nại không hợp lệ: người khiếu nại không phải nhân viên chính của phiếu.'
            );

            $locked->update([
                'status'        => 'accepted',
                'reviewer_id'   => auth()->id(),
                'reviewed_at'   => now(),
                'reviewer_note' => 'Chấp nhận khiếu nại — phiếu phạt sẽ được thu hồi.',
            ]);

            $penalty->update([
                'status'         => 'revoked',
                'revoked_by'     => auth()->id(),
                'revoked_at'     => now(),
                'revoked_reason' => 'Thu hồi do chấp nhận khiếu nại #' . $locked->id,
            ]);

            if ($penalty->total_points_deducted > 0) {
                EmployeeScore::create([
                    'employee_id'    => $penalty->employee_id,
                    'points'         => $penalty->total_points_deducted,
                    'reason'         => 'Hoàn điểm do khiếu nại được chấp nhận: ' . $penalty->code,
                    'type'           => 'adjustment',
                    'reference_type' => Penalty::class,
                    'reference_id'   => $penalty->id,
                ]);
                MonthlyEmployeeScore::refundFor($penalty->employee_id, $penalty->total_points_deducted, $approvedMonth, $approvedYear);
            }

            // Chỉ hoàn các thành viên liên đới CHƯA được hoàn riêng (refunded_at null)
            $refundedMemberIds = [];
            foreach ($penalty->members as $member) {
                if ($member->points_deducted > 0 && ! $member->refunded_at) {
                    $this->refundMember($member, $penalty, $approvedMonth, $approvedYear);
                    $refundedMemberIds[] = $member->id;
                }
            }

            // Phiếu đã thu hồi -> các khiếu nại pending khác của cùng phiếu không còn ý nghĩa
            $closedOthers = Appeal::closePendingForPenalty(
                $penalty->id,
                'Hệ thống tự đóng: phiếu phạt đã được thu hồi theo khiếu nại #' . $locked->id . '.',
                $locked->id,
                $refundedMemberIds
            );
        });

        $appeal->refresh()->loadMissing(['penalty.employee', 'penalty.violation']);
        $penalty = $appeal->penalty;
        $code    = $penalty?->code;

        activity()->causedBy(auth()->user())
            ->performedOn($appeal)
            ->inLog('appeal')
            ->withProperties(['penalty_code' => $code])
            ->log($memberOnly
                ? 'Chấp nhận khiếu nại liên đới — hoàn điểm riêng, giữ nguyên phiếu phạt ' . $code
                : 'Chấp nhận khiếu nại — thu hồi phiếu phạt ' . $code);

        // Log trên chính phiếu (hiện trong "Lịch sử xử lý" của phiếu), cùng dạng với revoke()
        if ($penalty) {
            activity()->causedBy(auth()->user())
                ->performedOn($penalty)
                ->inLog('penalty')
                ->withProperties([
                    'code'          => $code,
                    'employee_name' => $penalty->employee?->name,
                    'employee_code' => $penalty->employee?->code,
                    'violation'     => $penalty->violation?->name,
                    'appeal_id'     => $appeal->id,
                    'revoked_by'    => auth()->user()->name,
                ])
                ->log($memberOnly
                    ? 'Hoàn điểm liên đới do khiếu nại #' . $appeal->id . ' được chấp nhận — phiếu ' . $code
                    : 'Thu hồi phiếu phạt ' . $code . ' do khiếu nại #' . $appeal->id . ' được chấp nhận'
                        . ' — Hoàn ' . $penalty->total_points_deducted . ' điểm'
                        . ' — NV: ' . ($penalty->employee?->name ?? '—'));
        }

        $this->notifySafely(function () use ($appeal, $closedOthers) {
            $service = app(NotificationService::class);
            $service->notifyAppealResolved($appeal);
            foreach ($closedOthers as $other) {
                $service->notifyAppealResolved($other);
            }
        });

        return back()->with('success', $memberOnly
            ? 'Đã chấp nhận khiếu nại và hoàn điểm liên đới cho người khiếu nại (phiếu phạt giữ nguyên).'
            : 'Đã chấp nhận khiếu nại và thu hồi phiếu phạt!');
    }

    /** Hoàn điểm riêng 1 thành viên liên đới + đánh dấu refunded_at (gọi trong transaction đã khoá phiếu). */
    private function refundMember(PenaltyMember $member, Penalty $penalty, int $month, int $year): void
    {
        if ($member->points_deducted > 0) {
            EmployeeScore::create([
                'employee_id'    => $member->employee_id,
                'points'         => $member->points_deducted,
                'reason'         => 'Hoàn điểm liên đới do khiếu nại được chấp nhận: ' . $penalty->code,
                'type'           => 'adjustment',
                'reference_type' => Penalty::class,
                'reference_id'   => $penalty->id,
            ]);
            MonthlyEmployeeScore::refundFor($member->employee_id, $member->points_deducted, $month, $year);
        }

        $member->update(['refunded_at' => now()]);
    }

    public function reject(Request $request, Appeal $appeal)
    {
        $request->validate(['reviewer_note' => 'required|string|max:500']);

        DB::transaction(function () use ($request, $appeal) {
            $locked = Appeal::lockForUpdate()->findOrFail($appeal->id);
            abort_if($locked->status !== 'pending', 403, 'Khiếu nại này đã được xử lý.');

            $locked->update([
                'status'        => 'rejected',
                'reviewer_id'   => auth()->id(),
                'reviewed_at'   => now(),
                'reviewer_note' => $request->reviewer_note,
            ]);
        });

        $appeal->refresh()->loadMissing('penalty');
        activity()->causedBy(auth()->user())
            ->performedOn($appeal)
            ->inLog('appeal')
            ->withProperties(['penalty_code' => $appeal->penalty?->code, 'note' => $request->reviewer_note])
            ->log('Từ chối khiếu nại phiếu phạt ' . $appeal->penalty?->code);

        $this->notifySafely(fn() => app(NotificationService::class)->notifyAppealResolved($appeal));

        return back()->with('success', 'Đã từ chối khiếu nại.');
    }

    private function notifySafely(\Closure $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            Log::error('Appeal notification failed', ['error' => $e->getMessage()]);
        }
    }
}
