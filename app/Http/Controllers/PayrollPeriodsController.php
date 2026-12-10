<?php

namespace App\Http\Controllers;

use App\Exports\PayrollImportTemplate;
use App\Exports\PayrollPeriodExport;
use App\Http\Requests\Payroll\LockPayrollRequest;
use App\Http\Requests\Payroll\PayrollImportRequest;
use App\Http\Requests\Payroll\ReopenRequest;
use App\Http\Requests\Payroll\StorePayrollPeriodRequest;
use App\Models\Branch;
use App\Models\PayrollLine;
use App\Models\PayrollPeriod;
use App\Services\Hr\HrAccess;
use App\Support\TableSort;
use App\Services\Hr\Payroll\Exceptions\MissingPayrollParameter;
use App\Services\Hr\Payroll\PayrollAccess;
use App\Services\Hr\Payroll\PayrollManualInputImport;
use App\Services\Hr\Payroll\PayrollParameterResolver;
use App\Services\Hr\Payroll\PayrollPeriodService;
use App\Services\Hr\Payroll\PayrollReconciliationService;
use App\Services\Hr\Payroll\PayslipService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;

class PayrollPeriodsController extends Controller
{
    private const NO_STORE = 'no-store, private';

    public function index(Request $request, PayrollAccess $scope, HrAccess $access)
    {
        $user = $request->user();
        $visible = $scope->branchIds($user);
        $branches = $scope->branches($user);
        $branchId = $request->filled('branch') && $branches->contains('id', (int) $request->query('branch')) ? (int) $request->query('branch') : null;
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('month')) ? (string) $request->query('month') : null;
        $status = array_key_exists((string) $request->query('status'), PayrollPeriod::STATUSES) ? (string) $request->query('status') : null;

        $periods = PayrollPeriod::query()->with('branch:id,name')
            ->when($visible !== null, fn ($q) => $q->whereIn('branch_id', $visible))
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($month, fn ($q) => $q->whereDate('period_start', $month.'-01'))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('period_start')->orderBy('branch_id');

        $json = fn (string $key) => fn ($q, string $dir) => $q->orderByRaw("CAST(json_extract(payroll_periods.totals, '\$.{$key}') AS DECIMAL(20,0)) {$dir}");
        TableSort::apply($periods, $request, [
            'month' => 'payroll_periods.period_start',
            'branch' => fn ($q, string $dir) => $q->orderBy(Branch::query()->select('branches.name')->whereColumn('branches.id', 'payroll_periods.branch_id'), $dir),
            'status' => 'payroll_periods.status',
            'headcount' => $json('headcount'),
            'net' => $json('net'),
            'total_cost' => $json('total_cost'),
        ]);
        $periods = $periods->paginate(20)->withQueryString();

        return response()->view('payroll.index', [
            'periods' => $periods, 'branches' => $branches, 'branchId' => $branchId, 'month' => $month, 'status' => $status,
            'creatableBranches' => $branches->filter(fn ($b) => $access->manages($user, (int) $b->id, 'calculate-payroll'))->values(),
            'canCreate' => $user->can('calculate-payroll'),
        ])->header('Cache-Control', self::NO_STORE);
    }

    public function store(StorePayrollPeriodRequest $request, PayrollPeriodService $service, HrAccess $access)
    {
        $branch = Branch::query()->findOrFail((int) $request->input('branch_id'));
        abort_unless($access->manages($request->user(), (int) $branch->id, 'calculate-payroll'), 403);
        $period = $service->create($branch, Carbon::createFromFormat('Y-m-d', $request->input('month').'-01'), $request->user());

        return redirect()->route('payroll.show', $period)->with('success', "Đã tạo bảng lương tháng {$period->periodLabel()} của {$branch->name}. Hãy bấm Tính lương.");
    }

    public function show(Request $request, PayrollPeriod $period, PayrollPeriodService $service, PayrollReconciliationService $reconcile, PayrollParameterResolver $resolver, HrAccess $access)
    {
        return $this->render($request, $period, $service, $reconcile, $resolver, $access, (string) $request->query('tab', 'lines'));
    }

    public function reconcile(Request $request, PayrollPeriod $period, PayrollPeriodService $service, PayrollReconciliationService $reconcile, PayrollParameterResolver $resolver, HrAccess $access)
    {
        return $this->render($request, $period, $service, $reconcile, $resolver, $access, 'reconcile');
    }

    private function render(Request $request, PayrollPeriod $period, PayrollPeriodService $service, PayrollReconciliationService $reconcile, PayrollParameterResolver $resolver, HrAccess $access, string $tab)
    {
        $user = $request->user();
        $branchId = (int) $period->branch_id;
        abort_unless($access->manages($user, $branchId, 'view-payroll'), 403);
        $tab = in_array($tab, ['lines', 'reconcile', 'payslips', 'events'], true) ? $tab : 'lines';
        $period->load('branch:id,name', 'locker:id,name', 'approver:id,name', 'calculator:id,name');
        $lines = $period->lines()->with(['items', 'overrides:id,line_id,field', 'employee:id,is_office'])->orderBy('employee_code')->get();

        $columns = [];
        foreach ($lines as $line) {
            foreach ($line->items as $item) {
                $columns[$item->code] ??= ['name' => $item->name, 'group' => $item->group];
            }
        }
        $order = ['allowance' => 0, 'kpi' => 1, 'bonus' => 2, 'deduction' => 3];
        uasort($columns, fn ($a, $b) => ($order[$a['group']] ?? 9) <=> ($order[$b['group']] ?? 9));

        $open = $period->isOpen();
        $readiness = $open ? $service->readiness($period) : null;
        $data = [
            'period' => $period, 'lines' => $lines, 'columns' => $columns, 'tab' => $tab, 'totals' => $period->totals ?? [],
            'unverified' => $open ? $resolver->unverifiedFor($branchId, $period->period_start) : $service->unverifiedUsed($period),
            'readiness' => $readiness, 'unverifiedUsed' => $service->unverifiedUsed($period),
            'canCalculate' => $open && $access->manages($user, $branchId, 'calculate-payroll'),
            'canLock' => $open && $access->manages($user, $branchId, 'lock-payroll'),
            'canApprove' => $period->isLocked() && $access->manages($user, $branchId, 'approve-payroll'),
            'canReopen' => in_array($period->status, ['locked', 'approved'], true) && $access->manages($user, $branchId, 'reopen-payroll'),
            'canExport' => $access->manages($user, $branchId, 'export-payroll'),
            'canSend' => $access->manages($user, $branchId, 'send-payslips'),
            'canDelete' => $open && $access->manages($user, $branchId, 'calculate-payroll'),
            'payoutCounts' => $this->canReopenView($period, $access, $user) ? \App\Models\PayrollPayoutBatch::query()->where('period_id', $period->id)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status') : collect(),
            'myEmployeeId' => $user->employee?->id,
            'importPreview' => $request->session()->get($this->previewKey($period)),
            'reconciliation' => $tab === 'reconcile' ? $reconcile->compare($period) : null,
            'events' => $tab === 'events' ? $period->events()->with('actor:id,name')->orderByDesc('id')->get() : collect(),
            'payslips' => $tab === 'payslips' ? $period->payslips()->with('employee:id,code,name')->withCount(['questions as open_questions' => fn ($q) => $q->where('status', 'open')])->get() : collect(),
        ];

        return response()->view('payroll.show', $data)->header('Cache-Control', self::NO_STORE);
    }

    private function canReopenView(PayrollPeriod $period, HrAccess $access, $user): bool
    {
        return in_array($period->status, ['locked', 'approved'], true) && $access->manages($user, (int) $period->branch_id, 'reopen-payroll');
    }

    public function calculate(Request $request, PayrollPeriod $period, PayrollPeriodService $service, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $period->branch_id, 'calculate-payroll'), 403);
        try {
            $stats = $service->calculate($period, $request->user());
        } catch (MissingPayrollParameter|\DomainException $e) {
            return redirect()->route('payroll.show', $period)->withErrors(['calculate' => $e->getMessage()]);
        }

        return redirect()->route('payroll.show', $period)->with('success', "Đã tính lương cho {$stats['lines']} nhân viên.");
    }

    public function lock(LockPayrollRequest $request, PayrollPeriod $period, PayrollPeriodService $service, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $period->branch_id, 'lock-payroll'), 403);
        $service->lock($period, $request->user(), $request->boolean('acknowledge_unverified'));

        return redirect()->route('payroll.show', $period)->with('success', 'Đã chốt bảng lương. Bảng lương giờ chỉ đọc.');
    }

    public function approve(Request $request, PayrollPeriod $period, PayrollPeriodService $service, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $period->branch_id, 'approve-payroll'), 403);
        $service->approve($period, $request->user());

        return redirect()->route('payroll.show', $period)->with('success', 'Đã duyệt bảng lương.');
    }

    public function reopen(ReopenRequest $request, PayrollPeriod $period, PayrollPeriodService $service, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $period->branch_id, 'reopen-payroll'), 403);
        $service->reopen($period, $request->user(), (string) $request->input('reason'));

        return redirect()->route('payroll.show', $period)->with('success', 'Đã mở lại bảng lương. Các phiếu lương đã phát bị thu hồi.');
    }

    public function destroy(Request $request, PayrollPeriod $period, PayrollPeriodService $service, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $period->branch_id, 'calculate-payroll'), 403);
        $service->destroy($period, $request->user());

        return redirect()->route('payroll.index')->with('success', 'Đã xoá bảng lương đang mở.');
    }

    public function export(Request $request, PayrollPeriod $period, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $period->branch_id, 'export-payroll'), 403);
        $lines = $period->lines()->with('items')->orderBy('employee_code')->get();
        $columns = $this->itemColumns($lines);
        activity()->useLog('payroll')->performedOn($period)->causedBy($request->user())
            ->withProperties(['period_id' => $period->id, 'branch_id' => $period->branch_id, 'rows' => $lines->count()])->log('exported_payroll_period');

        return $this->noStore(Excel::download(new PayrollPeriodExport(PayrollPeriodExport::rows($lines, $columns), $columns), 'bang-luong-'.$period->period_start->format('Y-m').'-'.$period->branch_id.'.xlsx'));
    }

    public function print(Request $request, PayrollPeriod $period, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $period->branch_id, 'view-payroll'), 403);
        $lines = $period->lines()->with('items')->orderBy('employee_code')->get();

        return response()->view('payroll.print', ['period' => $period->load('branch:id,name'), 'lines' => $lines, 'columns' => $this->itemColumns($lines, true)])
            ->header('Cache-Control', self::NO_STORE);
    }

    public function importTemplate(Request $request, PayrollPeriod $period, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $period->branch_id, 'calculate-payroll'), 403);
        $rows = $period->lines()->orderBy('employee_code')->get(['employee_code'])->map(fn ($l) => [PayrollPeriodExport::safe($l->employee_code), '', '', '', '']);

        return $this->noStore(Excel::download(new PayrollImportTemplate($rows), 'mau-nhap-luong-'.$period->period_start->format('Y-m').'.xlsx'));
    }

    /** Hai bước: lần đầu xem trước (lưu phiên), lần có confirm=1 mới ghi. */
    public function import(PayrollImportRequest $request, PayrollPeriod $period, PayrollManualInputImport $import, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $period->branch_id, 'calculate-payroll'), 403);
        $key = $this->previewKey($period);
        if ($request->boolean('confirm')) {
            $preview = $request->session()->pull($key);
            if (! $preview || $preview['rows'] === []) {
                return redirect()->route('payroll.show', $period)->withErrors(['file' => 'Không có bản xem trước để xác nhận. Hãy tải tệp lên lại.']);
            }
            $count = $import->apply($period, $preview['rows'], $request->user());

            return redirect()->route('payroll.show', $period)->with('success', "Đã nhập dữ liệu cho {$count} nhân viên.");
        }
        $request->session()->put($key, $import->parse($period, $request->file('file')));

        return redirect()->route('payroll.show', $period)->with('success', 'Đã đọc tệp. Hãy kiểm tra bản xem trước rồi xác nhận.');
    }

    private function noStore($response)
    {
        $response->headers->set('Cache-Control', self::NO_STORE);

        return $response;
    }

    private function previewKey(PayrollPeriod $period): string
    {
        return 'payroll_import_preview_'.$period->id;
    }

    /** @return array<string, string> */
    private function itemColumns($lines, bool $withGroup = false): array
    {
        $cols = [];
        foreach ($lines as $line) {
            foreach ($line->items as $item) {
                $cols[$item->code] ??= $item->name;
            }
        }

        return $cols;
    }
}
