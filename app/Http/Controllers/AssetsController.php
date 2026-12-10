<?php

namespace App\Http\Controllers;

use App\Exports\AssetsExport;
use App\Http\Requests\AssetImportRequest;
use App\Http\Requests\AssetRenewRequest;
use App\Http\Requests\AssetRequest;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetCategory;
use App\Models\AssetHandoverDocument;
use App\Models\Branch;
use App\Models\Employee;
use App\Services\Hr\Assets\AssetAccess;
use App\Services\Hr\Assets\AssetImportService;
use App\Services\Hr\Assets\AssetValuationService;
use App\Services\Hr\HrAccess;
use App\Support\TableSort;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class AssetsController extends Controller
{
    public const TABS = ['list', 'holders', 'categories', 'documents', 'recall'];

    /** Cột hiển thị được chọn qua cols[]. */
    public const COLUMNS = [
        'category' => 'Nhóm', 'branch' => 'Chi nhánh', 'serial_no' => 'Serial', 'purchase_date' => 'Ngày mua', 'original_value' => 'Nguyên giá',
        'residual' => 'Còn lại', 'status' => 'Trạng thái', 'holder' => 'Người giữ', 'condition' => 'Tình trạng', 'vendor' => 'Nhà cung cấp', 'renewal' => 'Gia hạn',
    ];

    public const DEFAULT_COLUMNS = ['category', 'branch', 'purchase_date', 'original_value', 'residual', 'status', 'holder'];

    public const RENEWAL_DAYS = 30;

    public function __construct(private readonly AssetAccess $scope, private readonly AssetValuationService $valuation) {}

    private function query(Request $request)
    {
        $query = $this->scope->assets($request->user())->with(['category', 'branch', 'openAssignments.employee'])->orderBy('assets.code');
        if ($request->filled('search')) {
            $search = '%'.mb_substr((string) $request->query('search'), 0, 100).'%';
            $query->where(fn ($q) => $q->where('assets.code', 'like', $search)->orWhere('assets.name', 'like', $search)->orWhere('assets.serial_no', 'like', $search));
        }
        foreach (['type' => 'type', 'category' => 'asset_category_id', 'status' => 'status', 'branch' => 'branch_id'] as $param => $column) {
            if ($request->filled($param)) {
                $query->where('assets.'.$column, $request->query($param));
            }
        }
        if ($request->filled('employee_id')) {
            $query->whereHas('openAssignments', fn ($q) => $q->where('employee_id', $request->integer('employee_id')));
        }
        if ($request->query('renewal') === 'soon') {
            $query->where('assets.type', 'digital')->whereNotIn('assets.status', ['disposed', 'lost'])->whereNotNull('assets.renewal_date')
                ->where('assets.renewal_date', '<=', today()->addDays(self::RENEWAL_DAYS)->toDateString());
        }

        return $query;
    }

    public function index(Request $request, HrAccess $hr)
    {
        $user = $request->user();
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'list';
        $scopeIds = $this->scope->assets($user)->select('assets.id');
        $branches = $this->scope->branches($user);

        $totals = ['count' => 0, 'original' => 0.0, 'residual' => 0.0];
        $this->scope->assets($user)->where('status', '!=', 'disposed')
            ->select(['id', 'original_value', 'purchase_date', 'useful_life_months', 'status', 'disposed_on'])
            ->chunkById(1000, function ($chunk) use (&$totals) {
                $sum = $this->valuation->totals($chunk);
                $totals['count'] += $chunk->count();
                $totals['original'] += $sum['original'];
                $totals['residual'] += $sum['residual'];
            });
        $resignedIds = Employee::withTrashed()->where('is_active', false)->select('id');
        $stats = $totals + [
            'held' => AssetAssignment::whereNull('returned_on')->whereIn('asset_id', $scopeIds)->count(),
            'recall' => AssetAssignment::whereNull('returned_on')->whereIn('asset_id', $scopeIds)->whereIn('employee_id', $resignedIds)->count(),
            'renewal' => $this->scope->assets($user)->where('type', 'digital')->whereNotIn('status', ['disposed', 'lost'])->whereNotNull('renewal_date')
                ->where('renewal_date', '<=', today()->addDays(self::RENEWAL_DAYS)->toDateString())->count(),
        ];
        $recall = AssetAssignment::with(['employee:id,code,name,resigned_on', 'asset:id,code,name'])->whereNull('returned_on')
            ->whereIn('asset_id', $scopeIds)->whereIn('employee_id', $resignedIds)->orderBy('employee_id')->get()->groupBy('employee_id');

        $categories = AssetCategory::query()->with('branch:id,name')->withCount('assets')
            ->when($this->scope->branchIds($user) !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $this->scope->branchIds($user))))
            ->orderBy('sort_order')->orderBy('name')->get();
        $employees = $hr->employees($user)->orderBy('name')->get(['id', 'code', 'name', 'branch_id', 'team_id', 'employment_type', 'is_active']);

        $data = compact('tab', 'branches', 'stats', 'recall', 'categories', 'employees');
        $data['columns'] = $this->columns($request);

        if ($tab === 'list') {
            $assetQuery = $this->query($request);
            TableSort::apply($assetQuery, $request, [
                'code' => 'assets.code',
                'category' => fn ($q, string $dir) => $q->orderBy(AssetCategory::query()->select('asset_categories.name')->whereColumn('asset_categories.id', 'assets.asset_category_id'), $dir),
                'branch' => fn ($q, string $dir) => $q->orderBy(Branch::query()->select('branches.name')->whereColumn('branches.id', 'assets.branch_id'), $dir),
                'serial_no' => 'assets.serial_no',
                'purchase_date' => 'assets.purchase_date',
                'original_value' => 'assets.original_value',
                'status' => 'assets.status',
                'condition' => 'assets.condition',
                'vendor' => 'assets.vendor',
                'renewal' => 'assets.renewal_date',
            ]);
            $assets = $assetQuery->paginate(20)->withQueryString();
            $data += ['assets' => $assets, 'residuals' => $this->valuation->residuals($assets->items())];
        } elseif ($tab === 'holders') {
            $holders = AssetAssignment::query()->whereNull('returned_on')->whereIn('asset_id', $scopeIds)
                ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->integer('employee_id')))
                ->select('employee_id')->groupBy('employee_id')->orderBy('employee_id')->paginate(15)->withQueryString();
            $rows = AssetAssignment::query()->with(['asset.category', 'asset.branch', 'handoverDocument'])->whereNull('returned_on')
                ->whereIn('employee_id', $holders->pluck('employee_id'))->whereIn('asset_id', $scopeIds)->orderBy('assigned_on')->get()->groupBy('employee_id');
            $heldBy = Employee::withTrashed()->with(['team:id,name', 'branch:id,name'])->whereIn('id', $holders->pluck('employee_id'))->get()->keyBy('id');
            $data += ['holders' => $holders, 'holderRows' => $rows, 'holderEmployees' => $heldBy];
        } elseif ($tab === 'documents') {
            $ids = $this->scope->branchIds($user);
            $documents = AssetHandoverDocument::query()->with(['employee:id,code,name', 'branch:id,name'])->withCount(['handoverItems', 'returnItems'])
                ->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids))
                ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->integer('employee_id')))
                ->orderByDesc('issued_on')->orderByDesc('id');
            TableSort::apply($documents, $request, [
                'doc_no' => 'asset_handover_documents.doc_no',
                'kind' => 'asset_handover_documents.kind',
                'employee' => fn ($q, string $dir) => $q->orderBy(Employee::query()->select('employees.name')->whereColumn('employees.id', 'asset_handover_documents.employee_id'), $dir),
                'branch' => fn ($q, string $dir) => $q->orderBy(Branch::query()->select('branches.name')->whereColumn('branches.id', 'asset_handover_documents.branch_id'), $dir),
                'issued_on' => 'asset_handover_documents.issued_on',
                'items_count' => fn ($q, string $dir) => $q->orderByRaw('(handover_items_count + return_items_count) '.$dir),
            ]);
            $documents = $documents->paginate(20)->withQueryString();
            $data += ['documents' => $documents];
        }

        if ($user->can('assign-assets')) {
            $data['candidates'] = $this->scope->assets($user)->whereIn('status', ['stock', 'in_use'])->with('branch:id,name')
                ->select(['id', 'code', 'name', 'type', 'seats', 'branch_id', 'status'])->withCount('openAssignments')->orderBy('code')->limit(1000)->get()
                ->filter(fn (Asset $a) => $a->isDigital() ? $a->open_assignments_count < max(1, (int) $a->seats) : $a->open_assignments_count === 0)->values();
        }

        return view('assets.index', $data);
    }

    private function columns(Request $request): array
    {
        $picked = array_values(array_intersect(array_keys(self::COLUMNS), (array) $request->query('cols', [])));

        return $picked ?: self::DEFAULT_COLUMNS;
    }

    public function show(Request $request, Asset $asset)
    {
        $this->scope->asset($request->user(), $asset);
        $asset->load(['category', 'branch', 'openAssignments.employee']);
        $history = $asset->assignments()->with(['employee:id,code,name', 'handoverDocument:id,doc_no', 'returnDocument:id,doc_no'])->orderByDesc('assigned_on')->orderByDesc('id')->get();

        return view('assets.show', [
            'asset' => $asset, 'history' => $history, 'residual' => $this->valuation->residual($asset),
            'documentIds' => $history->pluck('handover_document_id')->merge($history->pluck('return_document_id'))->filter()->unique(),
        ]);
    }

    /** Nhóm phải áp dụng cho chi nhánh của tài sản. */
    private function assertCategoryFits(array $payload): void
    {
        $category = AssetCategory::query()->findOrFail($payload['asset_category_id']);
        if ($category->branch_id !== null && (int) $category->branch_id !== (int) $payload['branch_id']) {
            throw ValidationException::withMessages(['asset_category_id' => 'Nhóm này không áp dụng cho chi nhánh đã chọn.']);
        }
    }

    public function store(AssetRequest $request, HrAccess $access)
    {
        $payload = $request->payload();
        abort_unless($access->manages($request->user(), (int) $payload['branch_id'], 'create-assets'), 403);
        $this->assertCategoryFits($payload);
        if ($payload['status'] === 'in_use') {
            throw ValidationException::withMessages(['status' => 'Tài sản chỉ chuyển sang “Đang sử dụng” khi lập phiếu bàn giao.']);
        }
        $asset = Asset::create($payload + ['created_by' => $request->user()->id]);
        activity()->performedOn($asset)->causedBy($request->user())->withProperties(['code' => $asset->code])->log('created_asset');

        return redirect()->route('assets.index', ['tab' => 'list'])->with('success', "Đã thêm tài sản {$asset->code}.");
    }

    public function update(AssetRequest $request, Asset $asset, HrAccess $access)
    {
        $payload = $request->payload();
        DB::transaction(function () use ($request, $asset, $payload, $access) {
            $record = Asset::lockForUpdate()->findOrFail($asset->id);
            $user = $request->user();
            abort_unless($access->manages($user, (int) $record->branch_id, 'edit-assets') && $access->manages($user, (int) $payload['branch_id'], 'edit-assets'), 403);
            $this->assertCategoryFits($payload);

            $open = $record->openAssignments()->count();
            $errors = [];
            if ($payload['type'] !== $record->type && $record->assignments()->exists()) {
                $errors['asset_category_id'] = 'Tài sản đã có lịch sử bàn giao, không đổi sang nhóm khác loại.';
            }
            if ((int) $payload['branch_id'] !== (int) $record->branch_id && $open > 0) {
                $errors['branch_id'] = 'Tài sản đang được giao, hãy thu hồi trước khi chuyển chi nhánh.';
            }
            if ($open > 0 && $payload['status'] !== 'in_use') {
                $errors['status'] = 'Tài sản đang được giao, hãy lập phiếu thu hồi trước khi đổi trạng thái.';
            }
            if ($open === 0 && $payload['status'] === 'in_use') {
                $errors['status'] = 'Tài sản chỉ ở trạng thái “Đang sử dụng” khi có phiếu bàn giao.';
            }
            if ($record->isDigital() && $payload['type'] === 'digital' && (int) $payload['seats'] < $open) {
                $errors['seats'] = "Đang có {$open} lượt cấp, số lượt không được nhỏ hơn.";
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            $record->update($payload);
            if ($record->wasChanged()) {
                activity()->performedOn($record)->causedBy($user)->withProperties(['code' => $record->code, 'changed' => array_keys($record->getChanges())])->log('updated_asset');
            }
        });

        return redirect()->route('assets.index', $request->only('tab'))->with('success', 'Đã lưu thay đổi tài sản.');
    }

    public function renew(AssetRenewRequest $request, Asset $asset, HrAccess $access)
    {
        DB::transaction(function () use ($request, $asset, $access) {
            $record = Asset::lockForUpdate()->findOrFail($asset->id);
            abort_unless($access->manages($request->user(), (int) $record->branch_id, 'edit-assets'), 403);
            if (! $record->isDigital() || ! $record->renewal_cycle_months || in_array($record->status, ['disposed', 'lost'], true)) {
                throw ValidationException::withMessages(['renewal' => 'Chỉ gia hạn được tài sản số còn hoạt động và đã khai báo chu kỳ gia hạn.']);
            }
            $old = $record->renewal_date ?? today();
            $new = $old->copy()->addMonthsNoOverflow((int) $record->renewal_cycle_months);
            $record->update(['renewal_date' => $new->toDateString()] + ($request->filled('renewal_cost') ? ['renewal_cost' => $request->input('renewal_cost')] : []));
            activity()->performedOn($record)->causedBy($request->user())
                ->withProperties(['code' => $record->code, 'old' => $old->toDateString(), 'new' => $new->toDateString(), 'note' => $request->input('note')])->log('renewed_asset');
        });

        return redirect()->back()->with('success', 'Đã gia hạn, ngày gia hạn kế tiếp đã được cập nhật.');
    }

    public function destroy(Request $request, Asset $asset, HrAccess $access)
    {
        $blocked = false;
        DB::transaction(function () use ($request, $asset, $access, &$blocked) {
            $record = Asset::lockForUpdate()->findOrFail($asset->id);
            abort_unless($access->manages($request->user(), (int) $record->branch_id, 'delete-assets'), 403);
            if ($record->openAssignments()->exists()) {
                $blocked = true;

                return;
            }
            $record->delete();
            activity()->performedOn($record)->causedBy($request->user())->withProperties(['code' => $record->code])->log('deleted_asset');
        });

        return $blocked
            ? redirect()->route('assets.index')->with('error', 'Tài sản đang được giao cho nhân viên, hãy lập phiếu thu hồi trước khi xoá.')
            : redirect()->route('assets.index')->with('success', 'Đã xoá tài sản; lịch sử bàn giao được giữ nguyên.');
    }

    public function export(Request $request)
    {
        $rows = $this->query($request)->get();
        $residuals = $this->valuation->residuals($rows);
        $out = $rows->map(fn (Asset $a) => [$a->code, $a->name, $a->category?->name, $a->isDigital() ? 'Phần mềm / tài khoản' : 'Thiết bị vật lý', $a->branch?->name,
            $a->statusLabel(), $a->purchase_date?->format('d/m/Y'), (string) (float) $a->original_value, (string) $residuals[$a->id],
            $a->openAssignments->map(fn ($x) => $x->employee?->name)->filter()->implode(', '), $a->serial_no, $a->vendor, $a->condition,
            $a->plan_name, $a->isDigital() ? (string) $a->seats : null, $a->renewal_date?->format('d/m/Y')]);
        activity()->causedBy($request->user())->withProperties(['rows' => $out->count()])->log('exported_assets');

        return Excel::download(new AssetsExport($out), 'tai-san.xlsx');
    }

    public function importTemplate()
    {
        return response()->streamDownload(function () {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, AssetImportService::HEADERS);
            fclose($stream);
        }, 'mau-nhap-tai-san.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function import(AssetImportRequest $request, AssetImportService $importer)
    {
        $count = $importer->import($request->user(), $request->file('file'));

        return redirect()->route('assets.index')->with('success', "Đã nhập {$count} tài sản.");
    }
}
