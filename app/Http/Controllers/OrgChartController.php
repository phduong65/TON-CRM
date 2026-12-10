<?php

namespace App\Http\Controllers;

use App\Http\Requests\HeadcountQuotaRequest;
use App\Models\Branch;
use App\Models\Position;
use App\Models\Team;
use App\Services\Hr\HrAccess;
use App\Services\Hr\OrgChartService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrgChartController extends Controller
{
    public function index(Request $request, OrgChartService $service, HrAccess $access)
    {
        $user = $request->user();
        $view = in_array($request->query('view'), ['tree', 'table', 'positions'], true) ? $request->query('view') : 'tree';
        $branchId = $request->filled('branch_id') ? (int) $request->query('branch_id') : null;
        $showInactive = $request->boolean('show_inactive');

        $chart = $service->build($user, $branchId, $showInactive);

        $branchOptions = $user->can('manage-hr-all-branches')
            ? Branch::orderBy('name')->get(['id', 'name'])
            : Branch::whereKey($user->employee?->branch_id ?: 0)->get(['id', 'name']);
        // Modal "Thêm phòng ban" cần danh sách chi nhánh được phép tạo team
        $branches = $user->can('create-teams') ? Branch::orderBy('name')->get() : $branchOptions;

        $employeeBranches = collect();
        $employeeTeams = collect();
        $employeePositions = collect();
        if ($user->can('create-employees')) {
            $employeeBranches = $user->can('manage-hr-all-branches') ? $branchOptions
                : ($user->can('view-hr-team') ? $branchOptions : collect());
            $employeeTeams = Team::whereIn('branch_id', $employeeBranches->pluck('id'))->orderBy('name')->get(['id', 'branch_id', 'name']);
            $employeePositions = Position::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        }

        $parentOptions = Team::orderBy('name')->get(['id', 'name', 'branch_id']);
        $editableBranches = [];
        if ($user->can('edit-headcount')) {
            foreach ($chart['branches'] as $b) {
                if ($access->manages($user, (int) $b['id'], 'edit-headcount')) {
                    $editableBranches[$b['id']] = true;
                }
            }
        }

        // Chế độ "Theo vị trí": gom nhân sự của mọi team theo chức danh
        $positions = [];
        if ($view === 'positions') {
            foreach ($chart['branches'] as $b) {
                $stack = $b['teams'];
                $people = array_map(fn ($p) => $p + ['team' => 'Chưa phân đội'], $b['unassigned']);
                while ($stack) {
                    $t = array_shift($stack);
                    foreach ($t['people'] as $p) {
                        $people[] = $p + ['team' => $t['name']];
                    }
                    array_push($stack, ...$t['children']);
                }
                foreach ($people as $p) {
                    $positions[$p['position'] ?: 'Chưa có chức danh'][] = $p + ['branch' => $b['name']];
                }
            }
            ksort($positions);
        }

        return view('org-chart.index', compact('parentOptions', 'chart', 'view', 'branchId', 'showInactive', 'branchOptions', 'branches', 'editableBranches', 'positions', 'employeeBranches', 'employeeTeams', 'employeePositions'));
    }

    public function updateHeadcount(HeadcountQuotaRequest $request, Team $team, HrAccess $access)
    {
        $user = $request->user();
        abort_unless($access->manages($user, $team->branch_id, 'edit-headcount'), 403);

        $quota = (int) $request->validated('headcount_quota');

        DB::transaction(function () use ($team, $quota, $user) {
            $record = Team::lockForUpdate()->findOrFail($team->id);
            $old = (int) $record->headcount_quota;
            $record->update(['headcount_quota' => $quota]);

            activity()->causedBy($user)->performedOn($record)->inLog('team')
                ->withProperties(['old' => $old, 'new' => $quota, 'name' => $record->name])
                ->log('updated_team_headcount');
        });

        return back()->with('success', 'Đã cập nhật định biên.');
    }
}
