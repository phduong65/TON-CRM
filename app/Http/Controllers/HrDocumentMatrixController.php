<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\EmployeeDocumentType;
use App\Models\EmployeeFile;
use App\Models\Position;
use App\Models\Team;
use App\Services\Hr\DocumentComplianceService;
use App\Services\Hr\HrAccess;
use App\Support\TableSort;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class HrDocumentMatrixController extends Controller
{
    private const PER_PAGE = 30;

    public function index(Request $request, DocumentComplianceService $service, HrAccess $access)
    {
        $user = $request->user();
        $tab = in_array($request->query('tab'), ['matrix', 'person', 'types'], true) ? $request->query('tab') : 'matrix';

        $scope = $access->employees($user)->where('is_active', true);
        $branchOptions = $user->can('manage-hr-all-branches')
            ? Branch::orderBy('name')->get(['id', 'name'])
            : Branch::whereKey($user->employee?->branch_id ?: 0)->get(['id', 'name']);
        $branchId = $request->filled('branch_id') ? $request->integer('branch_id') : null;
        $teamId = $request->filled('team_id') ? $request->integer('team_id') : null;
        $teamOptions = Team::whereIn('branch_id', $branchOptions->pluck('id'))
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->orderBy('name')->get(['id', 'name', 'branch_id']);

        $data = compact('tab', 'branchOptions', 'teamOptions', 'branchId', 'teamId');
        $data['onlyMissing'] = $request->boolean('only_missing');
        $data['search'] = trim((string) $request->query('search', ''));
        $data['access'] = $access;
        $data['canManageTypes'] = $user->can('manage-document-types');

        if ($tab === 'types') {
            $data['allTypes'] = EmployeeDocumentType::with('branch:id,name')->orderBy('sort_order')->orderBy('id')->get();
            $data['positions'] = Position::orderBy('name')->get(['id', 'name']);
            $data['branches'] = Branch::orderBy('name')->get(['id', 'name']);

            return view('hr-document-matrix.index', $data);
        }

        if ($tab === 'person') {
            $peopleQuery = (clone $scope)->with(['branch:id,name', 'user:id,avatar'])->orderBy('name');
            if ($data['search'] !== '') {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($data['search'], 0, 100)).'%';
                $peopleQuery->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like));
            }
            $people = $peopleQuery->get(['id', 'code', 'name', 'branch_id', 'team_id', 'user_id']);
            $data['people'] = $people;
            $data['employee'] = null;
            $data['canSensitive'] = false;
            $data['checklist'] = null;
            if ($request->filled('employee_id')) {
                $employee = (clone $scope)->with(['branch', 'team', 'position'])->find($request->integer('employee_id'));
                abort_unless($employee, 403);
                $data['employee'] = $employee;
                $data['checklist'] = $service->forEmployee($employee);
                $data['canSensitive'] = $access->sensitive($user, $employee);
                $employee->load('user');
                if ($user->canAny(['view-employees', 'view-hr-profiles'])) {
                    $employee->load(['hrProfile', 'assignments.branch', 'assignments.team', 'assignments.position']);
                }
                if ($user->can('view-employee-contracts')) {
                    $employee->load(['contracts' => fn ($q) => $q->orderByDesc('starts_on')]);
                }
                if ($user->can('view-assets')) {
                    $employee->load(['openAssetAssignments.asset']);
                }
            }
            $data['waiverTypes'] = $service->types();

            return view('hr-document-matrix.index', $data);
        }

        // Tab ma trận
        $query = (clone $scope)->with(['branch:id,name', 'team:id,name', 'position:id,name'])->orderBy('name');
        $query->when($branchId, fn ($q) => $q->where('branch_id', $branchId));
        $query->when($teamId, fn ($q) => $q->where('team_id', $teamId));
        if ($data['search'] !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($data['search'], 0, 100)).'%';
            $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like));
        }

        TableSort::apply($query, $request, ['name' => 'employees.name']);

        $types = $service->types();
        $summaryRows = [];
        if ($data['onlyMissing']) {
            $all = $query->get();
            $rows = [];
            foreach ($all->chunk(500) as $chunk) {
                $rows += $service->matrix($chunk->values(), $types);
            }
            $missing = $all->filter(fn ($e) => $rows[$e->id]['missing_names'] !== [])->values();
            $page = LengthAwarePaginator::resolveCurrentPage();
            $employees = new LengthAwarePaginator($missing->forPage($page, self::PER_PAGE)->values(), $missing->count(), self::PER_PAGE, $page, ['path' => $request->url(), 'query' => $request->query()]);
            $summary = ['complete' => $all->count() - $missing->count(), 'total' => $all->count()];
            $summaryRows = $rows;
        } else {
            $summary = $service->summary(clone $query);
            $employees = $query->paginate(self::PER_PAGE)->withQueryString();
            $summaryRows = $service->matrix($employees->getCollection(), $types);
        }

        $fileEmployeeIds = $user->can('view-hr-profiles')
            ? $employees->getCollection()->filter(fn ($employee) => $access->sensitive($user, $employee))->pluck('id')
            : collect();
        $validFiles = EmployeeFile::query()
            ->whereIn('employee_id', $fileEmployeeIds)
            ->whereNotNull('document_type_id')
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', today()->toDateString()))
            ->orderByDesc('id')
            ->get(['id', 'employee_id', 'document_type_id', 'file_name', 'created_at', 'updated_at'])
            ->groupBy('employee_id')
            ->map(fn ($files) => $files->unique('document_type_id')->keyBy('document_type_id'));

        $data += ['types' => $types, 'employees' => $employees, 'rows' => $summaryRows, 'summary' => $summary, 'validFiles' => $validFiles];

        return view('hr-document-matrix.index', $data);
    }
}
