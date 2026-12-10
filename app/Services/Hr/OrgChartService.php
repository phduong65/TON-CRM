<?php

namespace App\Services\Hr;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class OrgChartService
{
    public const MAX_DEPTH = 8;

    public const NEW_HIRE_DAYS = 30;

    private ?\Carbon\CarbonInterface $newSince = null;

    private const LEADER_ROLES = ['director' => 'Giám đốc', 'manager' => 'Quản lý', 'team_leader' => 'Trưởng bộ phận'];

    /**
     * Cây Chi nhánh → Team (đệ quy) → nhân sự. Số query cố định, không phụ thuộc số nhân viên.
     *
     * @return array{branches: array<int, array<string, mixed>>, total_active: int, total_quota: int, over_count: int}
     */
    public function build(User $user, ?int $branchId = null, bool $showInactive = false): array
    {
        $access = app(HrAccess::class);

        $branchQuery = Branch::query()->orderBy('name');
        if (! $user->can('manage-hr-all-branches')) {
            $branchQuery->whereKey($user->employee?->branch_id ?: 0);
        }
        if ($branchId) {
            $branchQuery->whereKey($branchId);
        }
        $branches = $branchQuery->get(['id', 'name', 'code']);
        $branchIds = $branches->pluck('id')->all();

        $teams = Team::query()->whereIn('branch_id', $branchIds)
            ->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'branch_id', 'parent_id', 'code', 'name', 'is_active', 'headcount_quota', 'sort_order']);

        $employeeQuery = $access->employees($user)->whereIn('branch_id', $branchIds)
            ->with(['position:id,name', 'user:id,avatar', 'user.roles:id,name'])
            ->orderBy('name');
        if (! $showInactive) {
            $employeeQuery->where('is_active', true);
        }
        $employees = $employeeQuery->get();

        $employeesByTeam = $employees->groupBy(fn (Employee $e) => $e->team_id ?? 0);
        $teamsByBranch = $teams->groupBy('branch_id');

        $result = [];
        $totalActive = 0;
        $totalQuota = 0;
        $totalQuotaActive = 0;
        $totalVacancies = 0;
        $totalTeams = 0;
        $noLeader = 0;
        $overCount = 0;
        $newSince = now()->subDays(self::NEW_HIRE_DAYS)->startOfDay();
        $this->newSince = $newSince;

        foreach ($branches as $branch) {
            $branchTeams = $teamsByBranch->get($branch->id, collect());
            $ids = $branchTeams->pluck('id')->flip();
            $childrenByParent = $branchTeams->filter(fn (Team $t) => $t->parent_id && $ids->has($t->parent_id))->groupBy('parent_id');
            // Team có parent đã xoá / khác chi nhánh (không nằm trong $ids) hiển thị ở gốc
            $roots = $branchTeams->filter(fn (Team $t) => ! $t->parent_id || ! $ids->has($t->parent_id));

            $visited = [];
            $nodes = [];
            foreach ($roots as $root) {
                $nodes[] = $this->node($root, $childrenByParent, $employeesByTeam, $visited, 1);
            }
            // Team nằm trong vòng lặp (không với tới từ gốc nào) vẫn phải hiển thị ở gốc
            foreach ($branchTeams as $team) {
                if (! isset($visited[$team->id])) {
                    $nodes[] = $this->node($team, $childrenByParent, $employeesByTeam, $visited, 1);
                }
            }

            $unassignedList = $employeesByTeam->get(0, collect());
            $unassignedActive = $unassignedList->where('is_active', true)->count();
            // Nhân viên thuộc team đã bị xoá mềm cũng gom vào "chưa phân đội"
            $orphans = $employees->filter(fn (Employee $e) => $e->branch_id === $branch->id && $e->team_id && ! $ids->has($e->team_id));
            $unassignedList = $unassignedList->filter(fn (Employee $e) => $e->branch_id === $branch->id)->concat($orphans);
            $unassignedActive = $unassignedList->where('is_active', true)->count();

            $branchActive = array_sum(array_column($nodes, 'total_active')) + $unassignedActive;
            $branchQuota = array_sum(array_column($nodes, 'quota_sum'));
            $branchOver = array_sum(array_column($nodes, 'over_count'));
            $branchQuotaActive = array_sum(array_column($nodes, 'quota_active'));
            $branchVacancies = array_sum(array_column($nodes, 'vacancy_sum'));
            $branchTeams = array_sum(array_column($nodes, 'team_count'));
            $branchNoLeader = array_sum(array_column($nodes, 'no_leader_count'));

            $result[] = [
                'id' => $branch->id,
                'name' => $branch->name,
                'code' => $branch->code,
                'teams' => $nodes,
                'unassigned' => $this->people($unassignedList),
                'unassigned_active' => $unassignedActive,
                'total_active' => $branchActive,
                'quota_sum' => $branchQuota,
                'over_count' => $branchOver,
                'quota_active' => $branchQuotaActive,
                'vacancy_sum' => $branchVacancies,
                'team_count' => $branchTeams,
                'no_leader_count' => $branchNoLeader,
            ];
            $totalQuotaActive += $branchQuotaActive;
            $totalVacancies += $branchVacancies;
            $totalTeams += $branchTeams;
            $noLeader += $branchNoLeader;
            $totalActive += $branchActive;
            $totalQuota += $branchQuota;
            $overCount += $branchOver;
        }

        return [
            'branches' => $result,
            'total_active' => $totalActive,
            'total_quota' => $totalQuota,
            // Chỉ nhân sự đang làm thuộc các team CÓ đặt định biên — để so sánh công bằng với total_quota
            'total_quota_active' => $totalQuotaActive,
            'total_vacancies' => $totalVacancies,
            'total_teams' => $totalTeams,
            'no_leader_count' => $noLeader,
            'over_count' => $overCount,
        ];
    }

    /**
     * Các team đang vượt định biên (quota > 0 và nhân sự đang làm > quota). Dùng lại cho các module khác.
     */
    public function overQuotaTeams(User $user): Collection
    {
        $query = Team::query()->where('headcount_quota', '>', 0)
            ->withCount(['employees as active_count' => fn ($q) => $q->where('is_active', true)]);
        if (! $user->can('manage-hr-all-branches')) {
            $query->where('branch_id', $user->employee?->branch_id ?: 0);
        }

        return $query->get()->filter(fn (Team $t) => $t->active_count > $t->headcount_quota)->values();
    }

    private function node(Team $team, Collection $childrenByParent, Collection $employeesByTeam, array &$visited, int $depth): array
    {
        $visited[$team->id] = true;
        $members = $employeesByTeam->get($team->id, collect());
        $direct = $members->where('is_active', true)->count();
        $quota = (int) $team->headcount_quota;

        $children = [];
        if ($depth < self::MAX_DEPTH) {
            foreach ($childrenByParent->get($team->id, collect()) as $child) {
                if (! isset($visited[$child->id])) {
                    $children[] = $this->node($child, $childrenByParent, $employeesByTeam, $visited, $depth + 1);
                }
            }
        }

        $isOver = $quota > 0 && $direct > $quota;
        $people = $this->people($members);
        $hasLeader = collect($people)->contains(fn ($p) => $p['badge'] && $p['employee']->is_active);

        return [
            'id' => $team->id,
            'branch_id' => $team->branch_id,
            'parent_id' => $team->parent_id,
            'code' => $team->code,
            'name' => $team->name,
            'is_active' => (bool) $team->is_active,
            'quota' => $quota,
            'direct_active' => $direct,
            'total_active' => $direct + array_sum(array_column($children, 'total_active')),
            'vacancies' => max(0, $quota - $direct),
            'is_over' => $isOver,
            'quota_sum' => $quota + array_sum(array_column($children, 'quota_sum')),
            'over_count' => ($isOver ? 1 : 0) + array_sum(array_column($children, 'over_count')),
            'quota_active' => ($quota > 0 ? $direct : 0) + array_sum(array_column($children, 'quota_active')),
            'vacancy_sum' => max(0, $quota - $direct) + array_sum(array_column($children, 'vacancy_sum')),
            'team_count' => 1 + array_sum(array_column($children, 'team_count')),
            'has_leader' => $hasLeader,
            'no_leader_count' => ($hasLeader ? 0 : 1) + array_sum(array_column($children, 'no_leader_count')),
            'people' => $people,
            'children' => $children,
            'depth' => $depth,
        ];
    }

    private function people(Collection $employees): array
    {
        return $employees->map(function (Employee $e) {
            $roles = $e->user?->roles->pluck('name')->all() ?? [];
            $badge = null;
            $roleKey = null;
            foreach (self::LEADER_ROLES as $role => $label) {
                if (in_array($role, $roles, true)) {
                    $badge = $label;
                    $roleKey = $role;
                    break;
                }
            }
            $joined = $e->joined_at ? CarbonImmutable::parse($e->joined_at)->startOfDay() : null;
            $newSince = $this->newSince ?? now()->subDays(self::NEW_HIRE_DAYS)->startOfDay();

            return [
                'employee' => $e, 'badge' => $badge, 'role' => $roleKey, 'position' => $e->position?->name,
                'is_new' => (bool) ($joined && $joined->gte($newSince) && $joined->lte(CarbonImmutable::today())),
                'is_probation' => $e->employment_type === 'probation',
            ];
        })->sortBy(fn ($p) => $p['badge'] ? 0 : 1)->values()->all();
    }
}
