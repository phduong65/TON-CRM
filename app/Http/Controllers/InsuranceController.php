<?php

namespace App\Http\Controllers;

use App\Exports\InsuranceMonthlyExport;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\InsuranceChangeReport;
use App\Models\InsuranceMonthlyLine;
use App\Models\InsuranceUnitSetting;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Insurance\InsuranceListService;
use App\Services\Hr\Payroll\PayrollAccess;
use App\Services\Hr\Payroll\PayrollParameterResolver;
use App\Support\TableSort;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Bảo hiểm xã hội (M7): danh sách đóng theo tháng, biến động cần báo cơ quan BHXH, tổng theo quỹ, người không đóng.
 * Mọi số lấy từ bảng lương đã chốt (insurance_monthly_lines); màn hình này không tính lại tiền bảo hiểm.
 */
class InsuranceController extends Controller
{
    public const TABS = ['list' => 'Danh sách đóng', 'changes' => 'Cần báo cơ quan BHXH', 'funds' => 'Theo quỹ', 'skipped' => 'Không đóng tháng này'];

    private const NO_STORE = 'no-store, private';

    public function index(Request $request, PayrollAccess $scope, HrAccess $access, InsuranceListService $service, PayrollParameterResolver $resolver)
    {
        $user = $request->user();
        [$branches, $visible, $branchId] = $this->scope($request, $scope);
        $month = $this->month($request, $visible, $branchId);
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'list';
        $lines = $this->lines($visible, $branchId, $month);

        $data = [
            'tabs' => self::TABS, 'tab' => $tab, 'branches' => $branches, 'branchId' => $branchId, 'month' => $month->format('Y-m'), 'monthLabel' => $month->format('m/Y'),
            'totals' => $service->fundTotals($lines),
            'skippedCount' => (clone $lines)->where('is_insured', false)->count(),
            'unreportedCount' => $this->changes($visible, $branchId, $month)->whereNull('reported_at')->count(),
            'unverified' => $this->unverified($resolver, $branchId, $month),
            'canExport' => $user->can('export-insurance'),
            'canManage' => fn (?int $branch) => $access->manages($user, $branch, 'manage-insurance'),
        ];

        if ($tab === 'list') {
            $sorted = (clone $lines)->with('employee:id,code,name')->orderBy('branch_id')->orderBy('employee_id');
            TableSort::apply($sorted, $request, [
                'employee' => fn ($q, string $dir) => $q->orderBy(Employee::query()->select('employees.name')->whereColumn('employees.id', 'insurance_monthly_lines.employee_id'), $dir),
                'branch' => fn ($q, string $dir) => $q->orderBy(Branch::query()->select('branches.name')->whereColumn('branches.id', 'insurance_monthly_lines.branch_id'), $dir),
                'insured_salary' => 'insurance_monthly_lines.insured_salary',
                'base_social' => 'insurance_monthly_lines.base_social',
                'employee_total' => 'insurance_monthly_lines.employee_total',
                'employer_total' => 'insurance_monthly_lines.employer_total',
                'total' => 'insurance_monthly_lines.total',
                'change_type' => 'insurance_monthly_lines.change_type',
            ]);
            $data['lines'] = $sorted->paginate(50)->withQueryString();
            $data['branchNames'] = $branches->pluck('name', 'id');
        } elseif ($tab === 'changes') {
            $data['changes'] = $this->changes($visible, $branchId, $month)->with(['employee:id,code,name', 'branch:id,name', 'reporter:id,name'])
                ->orderByRaw('reported_at IS NOT NULL')->orderBy('period_start')->orderBy('id')->limit(300)->get();
        } elseif ($tab === 'skipped') {
            $data['skipped'] = (clone $lines)->where('is_insured', false)->with('employee:id,code,name')->orderBy('employee_id')->limit(500)->get();
            $data['branchNames'] = $branches->pluck('name', 'id');
        }

        return response()->view('insurance.index', $data)->header('Cache-Control', self::NO_STORE);
    }

    public function export(Request $request, PayrollAccess $scope, HrAccess $access)
    {
        $user = $request->user();
        [$branches, $visible, $branchId] = $this->scope($request, $scope);
        $month = $this->month($request, $visible, $branchId);
        // Mỗi chi nhánh trong phạm vi xuất đều phải có export-insurance (người không có phạm vi toàn hệ thống chỉ có đúng chi nhánh của mình).
        $targets = $branchId !== null ? [$branchId] : ($visible ?? $branches->pluck('id')->all());
        abort_if($targets === [], 403);
        foreach ($targets as $target) {
            abort_unless($access->manages($user, (int) $target, 'export-insurance'), 403);
        }
        $lines = $this->lines($visible, $branchId, $month)->with('employee:id,code,name')->orderBy('branch_id')->orderBy('employee_id')->get();
        activity()->useLog('insurance')->causedBy($user)
            ->withProperties(['branch_id' => $branchId ?? (count($targets) === 1 ? (int) $targets[0] : null), 'month' => $month->format('Y-m'), 'rows' => $lines->count()])->log('exported_insurance_list');

        return Excel::download(new InsuranceMonthlyExport($lines, $branches->pluck('name', 'id')->all()), 'bhxh-'.$month->format('Y-m').($branchId ? '-'.$branchId : '').'.xlsx', null,
            ['Cache-Control' => self::NO_STORE]);
    }

    /** @return array{0: \Illuminate\Database\Eloquent\Collection, 1: ?array<int, int>, 2: ?int} chi nhánh nhìn thấy, id nhìn thấy (null = tất cả), chi nhánh đang lọc */
    private function scope(Request $request, PayrollAccess $scope): array
    {
        $user = $request->user();
        $branches = $scope->branches($user);
        $visible = $scope->branchIds($user);
        $branchId = $request->filled('branch') && $branches->contains('id', (int) $request->query('branch')) ? (int) $request->query('branch') : null;
        if ($branchId === null && $visible !== null && count($visible) === 1) {
            $branchId = (int) $visible[0];
        }

        return [$branches, $visible, $branchId];
    }

    /** Tháng đang xem: từ ?month=Y-m, mặc định là tháng mới nhất đã có danh sách trong phạm vi, nếu chưa có thì tháng trước. */
    private function month(Request $request, ?array $visible, ?int $branchId): Carbon
    {
        $raw = (string) $request->query('month');
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $raw)) {
            return Carbon::createFromFormat('Y-m-d', $raw.'-01')->startOfDay();
        }
        $latest = InsuranceMonthlyLine::query()->frozenPeriod()->when($visible !== null, fn ($q) => $q->whereIn('branch_id', $visible))->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->max('period_start');

        return $latest ? Carbon::parse($latest)->startOfMonth() : today()->startOfMonth()->subMonthNoOverflow();
    }

    /** @return Builder<InsuranceMonthlyLine> */
    private function lines(?array $visible, ?int $branchId, Carbon $month): Builder
    {
        return InsuranceMonthlyLine::query()->frozenPeriod()->where('period_start', $month->toDateString())
            ->when($visible !== null, fn ($q) => $q->whereIn('branch_id', $visible))->when($branchId, fn ($q) => $q->where('branch_id', $branchId));
    }

    /** Biến động của tháng đang xem cùng mọi biến động chưa báo của các tháng trước đó. @return Builder<InsuranceChangeReport> */
    private function changes(?array $visible, ?int $branchId, Carbon $month): Builder
    {
        return InsuranceChangeReport::query()
            ->when($visible !== null, fn ($q) => $q->whereIn('branch_id', $visible))->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where(fn ($q) => $q->where('period_start', $month->toDateString())->orWhere(fn ($w) => $w->whereNull('reported_at')->where('period_start', '<', $month->toDateString())));
    }

    /** @return array<string, \App\Services\Hr\Payroll\ResolvedParameter> tham số nhóm bảo hiểm đang dùng nhưng chưa được xác nhận */
    private function unverified(PayrollParameterResolver $resolver, ?int $branchId, Carbon $month): array
    {
        return array_filter($resolver->unverifiedFor($branchId, $month->toDateString()), fn ($p, $key) => str_starts_with($key, 'insurance.'), ARRAY_FILTER_USE_BOTH);
    }
}
