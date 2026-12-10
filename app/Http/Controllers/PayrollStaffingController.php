<?php

namespace App\Http\Controllers;

use App\Exports\PayrollStaffingExport;
use App\Http\Requests\Payroll\ReopenRequest;
use App\Http\Requests\Payroll\StoreStaffingSheetRequest;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\PayrollStaffingLine;
use App\Models\PayrollStaffingSheet;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Payroll\PayrollAccess;
use App\Services\Hr\Payroll\PayrollComponentCatalog;
use App\Services\Hr\Payroll\PayrollParameterResolver;
use App\Services\Hr\Payroll\StaffingSheetService;
use App\Support\TableSort;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;

class PayrollStaffingController extends Controller
{
    public function index(Request $request, PayrollAccess $scope, PayrollParameterResolver $resolver, HrAccess $access)
    {
        $user = $request->user();
        $visible = $scope->branchIds($user);
        $branches = $scope->branches($user);
        $branchId = $request->filled('branch') && $branches->contains('id', (int) $request->query('branch')) ? (int) $request->query('branch') : null;
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('month')) ? (string) $request->query('month') : null;
        $status = array_key_exists((string) $request->query('status'), PayrollStaffingSheet::STATUSES) ? (string) $request->query('status') : null;

        $query = fn () => PayrollStaffingSheet::query()
            ->when($visible !== null, fn ($q) => $q->whereIn('branch_id', $visible))
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId));

        $sheets = $query()->with('branch:id,name', 'approver:id,name')->withCount('lines')
            ->when($month, fn ($q) => $q->where('period_start', $month.'-01'))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('period_start')->orderBy('branch_id');
        TableSort::apply($sheets, $request, [
            'month' => 'payroll_staffing_sheets.period_start',
            'branch' => fn ($q, string $dir) => $q->orderBy(Branch::query()->select('branches.name')->whereColumn('branches.id', 'payroll_staffing_sheets.branch_id'), $dir),
            'status' => 'payroll_staffing_sheets.status',
            'lines_count' => 'lines_count',
            'due_on' => 'payroll_staffing_sheets.due_on',
            'source' => 'payroll_staffing_sheets.source',
        ]);
        $sheets = $sheets->paginate(20)->withQueryString();

        $today = today()->toDateString();
        $overdue = $query()->where('status', 'draft')->whereNotNull('due_on')->whereDate('due_on', '<', $today)->count();
        $currentStart = today()->startOfMonth()->toDateString();
        $withCurrent = $query()->where('period_start', $currentStart)->pluck('branch_id');
        $missingCurrent = $branches->when($branchId, fn ($c) => $c->where('id', $branchId))->whereNotIn('id', $withCurrent)->count();

        return view('payroll-staffing.index', [
            'sheets' => $sheets, 'branches' => $branches, 'branchId' => $branchId, 'month' => $month, 'status' => $status,
            'overdue' => $overdue, 'missingCurrent' => $missingCurrent,
            'unverified' => $resolver->unverifiedFor($branchId, today()),
            'creatableBranches' => $branches->filter(fn ($b) => $access->manages($user, (int) $b->id, 'edit-payroll-staffing'))->values(),
            'canEdit' => $user->can('edit-payroll-staffing'),
        ]);
    }

    public function show(Request $request, PayrollStaffingSheet $sheet, StaffingSheetService $service, PayrollParameterResolver $resolver, PayrollComponentCatalog $catalog, HrAccess $access)
    {
        $user = $request->user();
        abort_unless($access->manages($user, (int) $sheet->branch_id, 'view-payroll-staffing'), 403);
        $sheet->load('branch:id,name', 'approver:id,name');
        $lines = $this->lines($sheet);
        $columns = $this->allowanceColumns($lines, $catalog, (int) $sheet->branch_id);

        $warningSummary = [];
        foreach ($lines as $line) {
            foreach ($line->warnings ?? [] as $w) {
                $warningSummary[$w] = ($warningSummary[$w] ?? 0) + 1;
            }
        }
        $missing = $service->missingParameters($sheet);
        $canEdit = $sheet->isDraft() && $access->manages($user, (int) $sheet->branch_id, 'edit-payroll-staffing');

        $addable = $canEdit
            ? Employee::query()->where('branch_id', $sheet->branch_id)->where('is_active', true)->whereNotIn('id', $lines->pluck('employee_id'))->orderBy('name')->get(['id', 'code', 'name', 'branch_id', 'team_id', 'employment_type'])
            : collect();

        return response()->view('payroll-staffing.show', [
            'sheet' => $sheet, 'lines' => $lines, 'columns' => $columns, 'warningSummary' => $warningSummary, 'missing' => $missing,
            'unverified' => $resolver->unverifiedFor((int) $sheet->branch_id, $sheet->period_start),
            'canEdit' => $canEdit,
            'canApprove' => $access->manages($user, (int) $sheet->branch_id, 'approve-payroll-staffing'),
            'canExport' => $access->manages($user, (int) $sheet->branch_id, 'export-payroll'),
            'canDelete' => $sheet->isDraft() && $access->manages($user, (int) $sheet->branch_id, 'edit-payroll-staffing'),
            'allowanceComponents' => $catalog->forBranch((int) $sheet->branch_id)->where('group', 'allowance')->values(),
            'addable' => $addable,
            'totals' => [
                'gross' => $lines->sum(fn ($l) => (int) round((float) $l->estimated_gross)),
                // Dòng chưa đủ dữ liệu (cost null) không cộng vào tổng và được đếm riêng để cảnh báo.
                'cost' => $lines->whereNotNull('estimated_employer_cost')->sum(fn ($l) => (int) round((float) $l->estimated_employer_cost)),
                'costMissing' => $lines->whereNull('estimated_employer_cost')->count(),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(StoreStaffingSheetRequest $request, StaffingSheetService $service, HrAccess $access)
    {
        $branch = Branch::query()->findOrFail((int) $request->input('branch_id'));
        abort_unless($access->manages($request->user(), (int) $branch->id, 'edit-payroll-staffing'), 403);
        $sheet = $service->create($branch, Carbon::createFromFormat('Y-m-d', $request->input('period_start')), $request->input('source'), $request->user());

        return redirect()->route('payroll-staffing.show', $sheet)->with('success', "Đã tạo cơ cấu nhân sự tháng {$sheet->periodLabel()} của {$branch->name}.");
    }

    public function sync(Request $request, PayrollStaffingSheet $sheet, StaffingSheetService $service, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $sheet->branch_id, 'edit-payroll-staffing'), 403);
        $stats = $service->sync($sheet, $request->user(), ! $request->boolean('reset_manual'));

        return redirect()->route('payroll-staffing.show', $sheet)
            ->with('success', "Đã đồng bộ từ hợp đồng: thêm {$stats['added']}, cập nhật {$stats['updated']}, bỏ {$stats['removed']} nhân viên.");
    }

    public function approve(Request $request, PayrollStaffingSheet $sheet, StaffingSheetService $service, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $sheet->branch_id, 'approve-payroll-staffing'), 403);
        $done = $service->approve($sheet, $request->user());

        return $done
            ? redirect()->route('payroll-staffing.show', $sheet)->with('success', 'Đã duyệt cơ cấu nhân sự. Bản này giờ chỉ đọc.')
            : redirect()->route('payroll-staffing.show', $sheet)->with('warning', 'Cơ cấu này đã được duyệt trước đó.');
    }

    public function reopen(ReopenRequest $request, PayrollStaffingSheet $sheet, StaffingSheetService $service, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $sheet->branch_id, 'approve-payroll-staffing'), 403);
        $service->reopen($sheet, $request->user(), (string) $request->input('reason'));

        return redirect()->route('payroll-staffing.show', $sheet)->with('success', 'Đã mở lại cơ cấu về bản nháp.');
    }

    public function export(Request $request, PayrollStaffingSheet $sheet, PayrollComponentCatalog $catalog, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $sheet->branch_id, 'export-payroll'), 403);
        $sheet->load('branch:id,name');
        $lines = $this->lines($sheet);
        $columns = $this->allowanceColumns($lines, $catalog, (int) $sheet->branch_id);
        activity()->useLog('payroll')->performedOn($sheet)->causedBy($request->user())
            ->withProperties(['sheet_id' => $sheet->id, 'branch_id' => $sheet->branch_id, 'rows' => $lines->count()])->log('exported_payroll_staffing_sheet');

        $response = Excel::download(new PayrollStaffingExport(PayrollStaffingExport::rows($sheet, $lines, $columns), $columns), 'co-cau-nhan-su-'.$sheet->period_start->format('Y-m').'-'.$sheet->branch_id.'.xlsx');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function destroy(Request $request, PayrollStaffingSheet $sheet, StaffingSheetService $service, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $sheet->branch_id, 'edit-payroll-staffing'), 403);
        try {
            $service->destroy($sheet, $request->user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('payroll-staffing.index')->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('payroll-staffing.index')->with('success', 'Đã xoá bản nháp cơ cấu nhân sự.');
    }

    /** Dòng của cơ cấu, sắp theo mã nhân viên (nạp nhân viên một lần). */
    private function lines(PayrollStaffingSheet $sheet)
    {
        return $sheet->lines()->with('employee:id,code,name,deleted_at')->get()
            ->sortBy(fn (PayrollStaffingLine $l) => $l->employee?->code ?? '')->values();
    }

    /** @return array<string, string> code => tên cột, theo thứ tự danh mục khoản lương */
    private function allowanceColumns($lines, PayrollComponentCatalog $catalog, int $branchId): array
    {
        $names = [];
        foreach ($lines as $line) {
            foreach ($line->allowances ?? [] as $a) {
                $names[$a['code']] ??= $a['name'];
            }
        }
        $order = $catalog->forBranch($branchId, false)->keys()->flip();
        uksort($names, fn ($a, $b) => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));

        return $names;
    }
}
