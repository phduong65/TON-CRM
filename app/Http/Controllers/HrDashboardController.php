<?php

namespace App\Http\Controllers;

use App\Services\Hr\HrDashboardService;
use App\Services\Hr\Payroll\PayrollDashboardDemoService;
use App\Services\Hr\HrAccess;
use App\Services\Hr\DocumentComplianceService;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Support\TableSort;
use Illuminate\Http\Request;

class HrDashboardController extends Controller
{
    public function index(Request $request, HrDashboardService $service)
    {
        $data = $this->dashboardData($request, $service);
        $demo = app(PayrollDashboardDemoService::class);
        $data['payrollDemoAvailable'] = $data['payroll'] !== null && $demo->available();
        $data['payrollDemo'] = $data['payrollDemoAvailable'] && $request->boolean('demo_payroll');
        if ($data['payrollDemo']) {
            $data['payroll'] = $demo->summary();
        }

        return view('hr-dashboard.index', $data);
    }
    public function events(Request $request, HrDashboardService $service)
    {
        return view('hr-dashboard.events', $this->dashboardData($request, $service));
    }

    public function urgent(Request $request, HrDashboardService $service)
    {
        return view('hr-dashboard.urgent', $this->dashboardData($request, $service));
    }

    private function dashboardData(Request $request, HrDashboardService $service): array
    {
        return $service->build(
            $request->user(),
            $request->query('month') ? (string) $request->query('month') : null,
            $request->filled('branch_id') ? $request->integer('branch_id') : null,
            $request->integer('range', 30),
            $request->query('group') ? (string) $request->query('group') : null,
        );
    }

    public function metric(Request $request, string $metric, HrAccess $access, DocumentComplianceService $compliance)
    {
        $titles = [
            'active' => 'Nhân viên đang làm',
            'joined' => 'Nhân viên vào trong tháng',
            'resigned' => 'Nhân viên nghỉ trong tháng',
            'probation' => 'Nhân viên thử việc',
            'docs' => 'Nhân viên đủ hồ sơ',
        ];
        abort_unless(isset($titles[$metric]), 404);
        $user = $request->user();
        abort_unless($user->canAny(['view-employees', 'view-hr-profiles']), 403);
        if ($metric === 'docs') {
            abort_unless($user->can('view-document-compliance'), 403);
        }

        $monthValue = (string) $request->query('month', '');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthValue)
            ? CarbonImmutable::createFromFormat('!Y-m', $monthValue)->startOfMonth()
            : CarbonImmutable::today()->startOfMonth();
        $branchId = $user->can('manage-hr-all-branches') && $request->filled('branch_id') ? $request->integer('branch_id') : null;
        $query = $access->employees($user)->with(['branch:id,name', 'team:id,name', 'user:id,avatar'])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('name')->orderBy('id');

        if ($metric === 'active' || $metric === 'probation' || $metric === 'docs') {
            $query->where('is_active', true);
        }
        if ($metric === 'probation') {
            $query->where('employment_type', 'probation');
        }
        if ($metric === 'joined' || $metric === 'resigned') {
            $column = $metric === 'joined' ? 'joined_at' : 'resigned_on';
            $query->where($column, '>=', $month->toDateString())->where($column, '<', $month->addMonth()->toDateString());
        }

        $nameOf = fn (string $model, string $fk) => fn ($q, $dir) => $q->orderBy($model::query()->select('name')->whereColumn((new $model)->getTable().'.id', 'employees.'.$fk)->limit(1), $dir);
        TableSort::apply($query, $request, [
            'name' => 'employees.name',
            'branch' => $nameOf(\App\Models\Branch::class, 'branch_id'),
            'team' => $nameOf(\App\Models\Team::class, 'team_id'),
            'date' => $metric === 'resigned' ? 'employees.resigned_on' : 'employees.joined_at',
            'status' => 'employees.is_active',
        ]);

        if ($metric === 'docs') {
            $all = $query->get();
            $types = $compliance->types();
            $complete = collect();
            foreach ($all->chunk(500) as $chunk) {
                $rows = $compliance->matrix($chunk->values(), $types);
                foreach ($chunk as $employee) {
                    if ($rows[$employee->id]['missing_names'] === []) {
                        $complete->push($employee);
                    }
                }
            }
            $page = max(1, LengthAwarePaginator::resolveCurrentPage());
            $employees = new LengthAwarePaginator($complete->forPage($page, 20)->values(), $complete->count(), 20, $page, ['path' => $request->url(), 'query' => $request->query()]);
        } else {
            $employees = $query->paginate(20)->withQueryString();
        }

        return view('hr-dashboard.metric', [
            'title' => $titles[$metric], 'metric' => $metric, 'employees' => $employees,
            'month' => $month, 'branchId' => $branchId,
        ]);
    }
}
