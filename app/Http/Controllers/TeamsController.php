<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTeamRequest;
use App\Http\Requests\UpdateTeamRequest;
use App\Models\Team;
use App\Models\Branch;
use App\Support\TableSort;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TeamsController extends Controller
{
    public function index(Request $request)
    {
        $query = Team::query();

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('name', 'like', "%$s%")->orWhere('code', 'like', "%$s%"));
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === '1');
        }

        $summary = (clone $query)->selectRaw(
            'COUNT(*) as total, SUM(CASE WHEN is_active = ? THEN 1 ELSE 0 END) as active, SUM(CASE WHEN is_active = ? THEN 1 ELSE 0 END) as inactive, COUNT(DISTINCT branch_id) as branches',
            [true, false]
        )->first();

        $teams = $query->with('branch')
            ->withCount(['employees', 'employees as active_employees_count' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('name');
        TableSort::apply($teams, $request, [
            'code' => 'teams.code',
            'name' => 'teams.name',
            'branch' => fn ($q, $dir) => $q->orderBy(Branch::query()->select('name')->whereColumn('branches.id', 'teams.branch_id')->limit(1), $dir),
            'employees_count' => 'employees_count',
            'headcount' => 'teams.headcount_quota',
            'status' => 'teams.is_active',
        ]);
        $teams = $teams->paginate(15)->withQueryString();
        $branches = Branch::orderBy('name')->get();
        // Team khả dụng cho select "Thuộc phòng ban cha" (JS lọc theo chi nhánh)
        $parentOptions = Team::orderBy('name')->get(['id', 'name', 'branch_id']);
        return view('teams.index', compact('teams', 'branches', 'parentOptions', 'summary'));
    }

    public function create()
    {
        $branches = Branch::orderBy('name')->get();
        return view('teams.form', compact('branches'));
    }

    public function store(StoreTeamRequest $request)
    {
        $validated = $request->validated();
        $validated['sort_order'] = $validated['sort_order'] ?? 0;

        $validated['is_office'] = $request->boolean('is_office');

        $team = Team::create($validated);

        activity()->causedBy(auth()->user())
            ->performedOn($team)
            ->inLog('team')
            ->withProperties(['code' => $team->code, 'name' => $team->name])
            ->log('Tạo đội nhóm ' . $team->name . ' (' . $team->code . ')');

        return redirect()->route('teams.index')
            ->with('success', 'Đội nhóm đã được tạo!');
    }

    public function show(Team $team)
    {
        return redirect()->route('teams.index');
    }

    public function edit(Team $team)
    {
        $branches = Branch::orderBy('name')->get();
        return view('teams.form', compact('team', 'branches'));
    }

    public function update(UpdateTeamRequest $request, Team $team)
    {
        $validated = $request->validated();
        if (($validated['sort_order'] ?? null) === null) {
            unset($validated['sort_order']); // không nhập thì giữ nguyên thứ tự hiện tại
        }

        $validated['is_office'] = $request->boolean('is_office');

        $team->update($validated);

        activity()->causedBy(auth()->user())
            ->performedOn($team)
            ->inLog('team')
            ->withProperties(['code' => $team->code, 'name' => $team->name])
            ->log('Cập nhật đội nhóm ' . $team->name . ' (' . $team->code . ')');

        return redirect()->route('teams.index')
            ->with('success', 'Đội nhóm đã được cập nhật!');
    }

    public function destroy(Team $team, Request $request)
    {
        if ($request->input('_delete_type') === 'permanent') {
            if ($team->employees()->where('is_active', true)->exists()) {
                return back()->with('error', 'Không thể xóa đội nhóm còn nhân viên đang hoạt động. Vui lòng chuyển nhân viên sang đội khác trước.');
            }

            DB::transaction(function () use ($team) {
                activity()->causedBy(auth()->user())
                    ->performedOn($team)
                    ->inLog('team')
                    ->withProperties(['code' => $team->code, 'name' => $team->name])
                    ->log('Xóa đội nhóm ' . $team->name . ' (' . $team->code . ')');

                $team->delete();
            });

            return redirect()->route('teams.index')
                ->with('success', 'Đội nhóm đã được xóa khỏi hệ thống!');
        }

        $team->update(['is_active' => false]);

        activity()->causedBy(auth()->user())
            ->performedOn($team)
            ->inLog('team')
            ->withProperties(['code' => $team->code, 'name' => $team->name])
            ->log('Vô hiệu hóa đội nhóm ' . $team->name . ' (' . $team->code . ')');

        return redirect()->route('teams.index')
            ->with('success', 'Đội nhóm đã được vô hiệu hóa!');
    }
}
