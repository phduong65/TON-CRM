<?php

namespace App\Http\Controllers;

use App\Exports\PayoutBankExport;
use App\Http\Requests\Payroll\StorePayoutBatchRequest;
use App\Http\Requests\Payroll\VoidPayoutRequest;
use App\Models\Branch;
use App\Models\PayrollPayoutBatch;
use App\Models\PayrollPeriod;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Payroll\PayoutService;
use App\Services\Hr\Payroll\PayrollAccess;
use App\Support\TableSort;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;

/** Bảng chi lương (M6d): lập lô, xuất file ngân hàng, in phiếu tiền mặt, đánh dấu đã chi, huỷ. */
class PayoutsController extends Controller
{
    private const NO_STORE = 'no-store, private';

    public function index(Request $request, PayrollAccess $scope, HrAccess $access, PayoutService $service)
    {
        $user = $request->user();
        $visible = $scope->branchIds($user);
        $branches = $scope->branches($user);
        $branchId = $request->filled('branch') && $branches->contains('id', (int) $request->query('branch')) ? (int) $request->query('branch') : null;
        $type = array_key_exists((string) $request->query('type'), PayrollPayoutBatch::TYPES) ? (string) $request->query('type') : null;
        $status = array_key_exists((string) $request->query('status'), PayrollPayoutBatch::STATUSES) ? (string) $request->query('status') : null;

        $batches = PayrollPayoutBatch::query()->with(['branch:id,name', 'period:id,period_start'])
            ->when($visible !== null, fn ($q) => $q->whereIn('branch_id', $visible))
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('id');
        TableSort::apply($batches, $request, [
            'code' => 'payroll_payout_batches.code',
            'month' => fn ($q, string $dir) => $q->orderBy(PayrollPeriod::query()->select('payroll_periods.period_start')->whereColumn('payroll_periods.id', 'payroll_payout_batches.period_id'), $dir),
            'branch' => fn ($q, string $dir) => $q->orderBy(Branch::query()->select('branches.name')->whereColumn('branches.id', 'payroll_payout_batches.branch_id'), $dir),
            'type' => 'payroll_payout_batches.type',
            'status' => 'payroll_payout_batches.status',
            'person_count' => 'payroll_payout_batches.person_count',
            'total_amount' => 'payroll_payout_batches.total_amount',
        ]);
        $batches = $batches->paginate(20)->withQueryString();

        $approved = PayrollPeriod::query()->with('branch:id,name')->where('status', 'approved')
            ->when($visible !== null, fn ($q) => $q->whereIn('branch_id', $visible))
            ->orderByDesc('period_start')->orderBy('branch_id')->limit(50)->get();
        $progress = $service->progressMany($approved->pluck('id')->all());
        $creatable = $approved->filter(fn ($p) => $access->manages($user, (int) $p->branch_id, 'create-payouts'))->values();
        $selected = $request->filled('period') ? $creatable->firstWhere('id', (int) $request->query('period')) : null;

        return response()->view('payouts.index', [
            'batches' => $batches, 'branches' => $branches, 'branchId' => $branchId, 'type' => $type, 'status' => $status,
            'approved' => $approved, 'progress' => $progress, 'creatable' => $creatable, 'selected' => $selected,
            'candidates' => $selected ? $service->candidates($selected) : collect(),
            'canCreate' => $creatable->isNotEmpty(),
        ])->header('Cache-Control', self::NO_STORE);
    }

    public function store(StorePayoutBatchRequest $request, PayoutService $service)
    {
        $period = PayrollPeriod::query()->findOrFail((int) $request->input('period_id'));
        $batch = $service->create($period, (string) $request->input('type'), $request->input('line_ids'), $request->user());

        return redirect()->route('payouts.show', $batch)->with('success', "Đã lập bảng chi {$batch->code} cho {$batch->person_count} người.");
    }

    /** Mặc định che số tài khoản cho mọi người; chỉ nút "Hiện số tài khoản" (POST, có audit) mới hiện đầy đủ. */
    public function show(Request $request, PayrollPayoutBatch $batch, HrAccess $access)
    {
        return $this->render($request, $batch, $access, false);
    }

    public function reveal(Request $request, PayrollPayoutBatch $batch, HrAccess $access, PayoutService $service)
    {
        $user = $request->user();
        abort_unless($access->manages($user, (int) $batch->branch_id, 'view-payouts') && $user->can('view-sensitive-employee-data'), 403);
        abort_unless($batch->type === 'bank', 422, 'Chỉ bảng chi chuyển khoản có số tài khoản.');
        // Nhật ký chỉ ghi mã lô, số người: KHÔNG ghi số tài khoản.
        $service->log($batch, $user, 'revealed_payout_accounts');

        return $this->render($request, $batch, $access, true);
    }

    private function render(Request $request, PayrollPayoutBatch $batch, HrAccess $access, bool $reveal)
    {
        abort_unless($access->manages($request->user(), (int) $batch->branch_id, 'view-payouts'), 403);
        $batch->load(['period:id,branch_id,period_start,period_end,status', 'branch:id,name', 'lines.employee:id,code,name']);
        $user = $request->user();
        $sensitive = $user->can('view-sensitive-employee-data');

        return response()->view('payouts.show', [
            'batch' => $batch, 'period' => $batch->period, 'lines' => $batch->lines->sortBy(fn ($l) => $l->employee?->code)->values(), 'sensitive' => $sensitive, 'reveal' => $reveal && $sensitive,
            'canManage' => $access->manages($user, (int) $batch->branch_id, 'create-payouts'),
            'canExport' => $batch->type === 'bank' && ! $batch->isVoid() && $sensitive && $access->manages($user, (int) $batch->branch_id, 'export-payouts'),
        ])->header('Cache-Control', self::NO_STORE);
    }

    /** File ngân hàng có số tài khoản đã giải mã: cần export-payouts VÀ view-sensitive-employee-data. Stream thẳng, không lưu file. */
    public function export(Request $request, PayrollPayoutBatch $batch, PayoutService $service, HrAccess $access)
    {
        $user = $request->user();
        abort_unless($access->manages($user, (int) $batch->branch_id, 'export-payouts') && $user->can('view-sensitive-employee-data'), 403);
        abort_unless($batch->type === 'bank', 422, 'Chỉ xuất file ngân hàng cho bảng chi chuyển khoản.');
        abort_if($batch->isVoid(), 422, 'Bảng chi đã huỷ, không xuất file được.');
        $batch->load('period:id,period_start');
        $contents = Excel::raw(new PayoutBankExport($batch), ExcelWriter::XLSX);
        $service->markExported($batch, $user);

        return response($contents, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="chi-luong-'.$batch->code.'.xlsx"',
            'Cache-Control' => self::NO_STORE,
        ]);
    }

    /** Phiếu chi tiền mặt có cột ký nhận. Không chứa thông tin ngân hàng. */
    public function print(Request $request, PayrollPayoutBatch $batch, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $batch->branch_id, 'view-payouts'), 403);
        abort_unless($batch->type === 'cash', 422, 'Chỉ in phiếu cho bảng chi tiền mặt.');
        abort_if($batch->isVoid(), 422, 'Bảng chi đã huỷ, không in được.');
        $batch->load(['period:id,period_start', 'branch:id,name', 'lines.employee:id,code,name']);

        return response()->view('payouts.print', ['batch' => $batch, 'lines' => $batch->lines->sortBy(fn ($l) => $l->employee?->code)->values()])
            ->header('Cache-Control', self::NO_STORE);
    }

    public function markPaid(Request $request, PayrollPayoutBatch $batch, PayoutService $service, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $batch->branch_id, 'create-payouts'), 403);
        $service->markPaid($batch, $request->user());

        return redirect()->route('payouts.show', $batch)->with('success', 'Đã đánh dấu bảng chi là đã chi.');
    }

    public function void(VoidPayoutRequest $request, PayrollPayoutBatch $batch, PayoutService $service, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $batch->branch_id, 'create-payouts'), 403);
        $service->void($batch, (string) $request->input('reason'), $request->user(), $request->boolean('confirm_not_processed'));

        return redirect()->route('payouts.index')->with('success', "Đã huỷ bảng chi {$batch->code}. Các dòng lương được nhả để lập lại.");
    }
}
