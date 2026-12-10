<?php

namespace App\Http\Controllers;

use App\Http\Requests\TeamApproversRequest;
use App\Models\Team;
use App\Models\TeamLeaveApprover;
use App\Models\User;
use App\Services\Hr\Approvals\TeamApproverResolver;
use App\Services\Hr\HrAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Cấu hình người duyệt đơn nghỉ phép / yêu cầu theo từng đội nhóm. Chỉ CỘNG THÊM: quản lý và giám đốc
 * vẫn duyệt mọi đơn như cũ (xem TeamApproverResolver). Không áp dụng cho đơn đổi ca.
 */
class TeamApproversController extends Controller
{
    public function index(Request $request, TeamApproverResolver $resolver)
    {
        $user = $request->user();
        $teams = $this->scopedTeams($user)
            ->with(['branch:id,name', 'leaveApprovers:id,team_id,user_id'])
            ->withCount(['activeEmployees as members_count'])
            ->orderBy('teams.branch_id')->orderBy('teams.name')->get(['teams.id', 'teams.name', 'teams.branch_id']);

        $candidates = $resolver->candidateUsers()->orderBy('users.name')->get(['users.id', 'users.name', 'users.email']);
        // Người đang được cấu hình nhưng không còn đủ điều kiện vẫn phải hiện tên để gỡ được.
        $missingIds = $teams->flatMap(fn (Team $t) => $t->leaveApprovers->pluck('user_id'))->unique()->diff($candidates->pluck('id'));
        $extra = $missingIds->isEmpty() ? collect() : User::query()->whereIn('id', $missingIds)->get(['id', 'name', 'email']);
        $namesById = $candidates->concat($extra)->pluck('name', 'id');

        return view('team-approvers.index', [
            'teams' => $teams,
            'candidates' => $candidates,
            'namesById' => $namesById,
            'maxApprovers' => TeamApproversRequest::MAX_APPROVERS,
        ]);
    }

    public function update(TeamApproversRequest $request, Team $team, HrAccess $hr)
    {
        abort_unless($hr->manages($request->user(), (int) $team->branch_id, 'manage-team-approvers'), 403);
        $ids = collect($request->validated('user_ids') ?? [])->map(fn ($id) => (int) $id)->unique()->values();

        $diff = DB::transaction(function () use ($team, $ids, $request) {
            Team::lockForUpdate()->findOrFail($team->id);
            $current = TeamLeaveApprover::query()->where('team_id', $team->id)->pluck('user_id')->map(fn ($id) => (int) $id);
            $removed = $current->diff($ids)->values();
            $added = $ids->diff($current)->values();
            if ($removed->isNotEmpty()) {
                TeamLeaveApprover::query()->where('team_id', $team->id)->whereIn('user_id', $removed)->delete();
            }
            foreach ($added as $userId) {
                TeamLeaveApprover::create(['team_id' => $team->id, 'user_id' => $userId, 'created_by' => $request->user()->id]);
            }

            return ['added' => $added, 'removed' => $removed];
        });

        if ($diff['added']->isNotEmpty() || $diff['removed']->isNotEmpty()) {
            $names = User::query()->whereIn('id', $diff['added']->merge($diff['removed']))->pluck('name', 'id');
            activity()->performedOn($team)->causedBy($request->user())->inLog('team_approvers')
                ->withProperties([
                    'added' => $diff['added']->map(fn ($id) => $names[$id] ?? "#{$id}")->all(),
                    'removed' => $diff['removed']->map(fn ($id) => $names[$id] ?? "#{$id}")->all(),
                ])->log('updated_team_approvers');
        }

        return redirect()->route('team-approvers.index')->with('success', 'Đã cập nhật người duyệt đơn của '.$team->name.'.');
    }

    /** Đội nhóm trong phạm vi: toàn hệ thống hoặc chi nhánh của người dùng. */
    private function scopedTeams(User $user): Builder
    {
        $query = Team::query();
        if ($user->can('manage-hr-all-branches')) {
            return $query;
        }
        if ($user->can('view-hr-team') && $user->employee?->branch_id) {
            return $query->where('teams.branch_id', $user->employee->branch_id);
        }

        return $query->whereRaw('1 = 0');
    }
}
