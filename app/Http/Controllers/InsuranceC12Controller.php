<?php

namespace App\Http\Controllers;

use App\Http\Requests\Insurance\InsuranceC12Request;
use App\Models\Branch;
use App\Models\InsuranceC12Record;
use App\Models\InsuranceUnitSetting;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Insurance\C12ReconciliationService;
use App\Services\Hr\Payroll\PayrollAccess;
use App\Services\Hr\PrivateUpload;
use App\Support\TableSort;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Mẫu C12 của cơ quan BHXH: nhập tay số liệu + đính kèm file (lưu private), tự đối soát với danh sách đóng BHXH của hệ thống. */
class InsuranceC12Controller extends Controller
{
    private const NO_STORE = 'no-store, private';

    private const TRACKED = ['unit_code', 'headcount', 'insured_salary_fund', 'amount_due', 'amount_paid', 'prior_balance', 'late_interest', 'file_name', 'note'];

    public function index(Request $request, PayrollAccess $scope, HrAccess $access)
    {
        $user = $request->user();
        $branches = $scope->branches($user);
        $visible = $scope->branchIds($user);
        $branchId = $request->filled('branch') && $branches->contains('id', (int) $request->query('branch')) ? (int) $request->query('branch') : null;
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('month')) ? (string) $request->query('month') : null;

        $records = InsuranceC12Record::query()->with(['branch:id,name', 'enteredBy:id,name'])
            ->when($visible !== null, fn ($q) => $q->whereIn('branch_id', $visible))
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($month, fn ($q) => $q->where('period_start', $month.'-01'))
            ->orderByDesc('period_start')->orderBy('branch_id');
        TableSort::apply($records, $request, [
            'month' => 'insurance_c12_records.period_start',
            'branch' => fn ($q, string $dir) => $q->orderBy(Branch::query()->select('branches.name')->whereColumn('branches.id', 'insurance_c12_records.branch_id'), $dir),
            'headcount' => 'insurance_c12_records.headcount',
            'insured_salary_fund' => 'insurance_c12_records.insured_salary_fund',
            'amount_due' => 'insurance_c12_records.amount_due',
            'match_status' => 'insurance_c12_records.match_status',
            'debt' => fn ($q, string $dir) => $q->orderByRaw('CASE WHEN insurance_c12_records.prior_balance < 0 OR insurance_c12_records.late_interest > 0 THEN 1 ELSE 0 END '.$dir),
        ]);
        $records = $records->paginate(20)->withQueryString();

        $uploadBranches = $branches->filter(fn ($b) => $access->manages($user, (int) $b->id, 'upload-c12'))->values();

        return response()->view('insurance.c12', [
            'records' => $records, 'branches' => $branches, 'branchId' => $branchId, 'month' => $month, 'uploadBranches' => $uploadBranches,
            'canUpload' => $uploadBranches->isNotEmpty(),
            'canEditRecord' => fn (InsuranceC12Record $r) => $access->manages($user, (int) $r->branch_id, 'upload-c12'),
            'defaultUnitCodes' => InsuranceUnitSetting::query()->whereIn('branch_id', $branches->pluck('id'))->pluck('unit_code', 'branch_id'),
        ])->header('Cache-Control', self::NO_STORE);
    }

    public function store(InsuranceC12Request $request, PrivateUpload $uploads, C12ReconciliationService $reconciler)
    {
        $branchId = (int) $request->input('branch_id');
        $period = Carbon::createFromFormat('Y-m-d', $request->input('month').'-01')->startOfDay();
        if (InsuranceC12Record::query()->where('branch_id', $branchId)->where('period_start', $period->toDateString())->exists()) {
            throw ValidationException::withMessages(['month' => 'Đã có số liệu C12 của chi nhánh này trong tháng đó. Hãy dùng nút Sửa.']);
        }
        $path = $uploads->store($request->file('file'), 'insurance/c12');
        try {
            $record = DB::transaction(function () use ($request, $branchId, $period, $path) {
                return InsuranceC12Record::query()->create($this->fields($request, $branchId)
                    + ['branch_id' => $branchId, 'period_start' => $period->toDateString(), 'file_path' => $path,
                        'file_name' => $this->safeName($request->file('file')->getClientOriginalName()), 'entered_by' => $request->user()->id]);
            });
        } catch (UniqueConstraintViolationException) {
            $uploads->discard($path);
            throw ValidationException::withMessages(['month' => 'Đã có số liệu C12 của chi nhánh này trong tháng đó. Hãy dùng nút Sửa.']);
        } catch (\Throwable $e) {
            $uploads->discard($path);
            throw $e;
        }
        $result = $reconciler->reconcile($record);
        $this->log($record, $request, 'created_insurance_c12', ['new' => $record->only(self::TRACKED)]);

        return redirect()->route('insurance.c12.index', ['branch' => $branchId, 'month' => $period->format('Y-m')])->with('success', $this->message('Đã lưu số liệu C12.', $result));
    }

    public function update(InsuranceC12Request $request, InsuranceC12Record $record, PrivateUpload $uploads, C12ReconciliationService $reconciler)
    {
        $old = $record->only(self::TRACKED);
        $oldPath = $record->file_path;
        $newPath = $request->hasFile('file') ? $uploads->store($request->file('file'), 'insurance/c12') : null;
        try {
            DB::transaction(function () use ($request, $record, $newPath) {
                $row = InsuranceC12Record::query()->lockForUpdate()->findOrFail($record->id);
                $row->fill($this->fields($request, (int) $row->branch_id));
                if ($newPath) {
                    $row->file_path = $newPath;
                    $row->file_name = $this->safeName($request->file('file')->getClientOriginalName());
                }
                $row->entered_by = $request->user()->id;
                $row->save();
            });
        } catch (\Throwable $e) {
            $uploads->discard($newPath);
            throw $e;
        }
        if ($newPath) {
            $uploads->discard($oldPath);
        }
        $record->refresh();
        $result = $reconciler->reconcile($record);
        // Lịch sử sửa nằm trong nhật ký (số cũ và số mới); số liệu C12 không phải chuỗi nhạy cảm.
        $this->log($record, $request, 'updated_insurance_c12', ['old' => $old, 'new' => $record->only(self::TRACKED), 'file_replaced' => $newPath !== null]);

        return redirect()->route('insurance.c12.index', ['branch' => $record->branch_id, 'month' => $record->period_start->format('Y-m')])->with('success', $this->message('Đã cập nhật số liệu C12.', $result));
    }

    public function download(Request $request, InsuranceC12Record $record, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $record->branch_id, 'view-insurance'), 403);
        abort_unless($record->file_path && Storage::disk('local')->exists($record->file_path), 404);
        $this->log($record, $request, 'downloaded_insurance_c12', []);

        return Storage::disk('local')->download($record->file_path, $this->safeName($record->file_name ?: 'c12'), ['Cache-Control' => self::NO_STORE, 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @return array<string, mixed> */
    private function fields(InsuranceC12Request $request, int $branchId): array
    {
        $unit = trim((string) $request->input('unit_code'));
        if ($unit === '') {
            $unit = (string) (InsuranceUnitSetting::query()->where('branch_id', $branchId)->value('unit_code') ?? '');
        }

        return [
            'unit_code' => $unit !== '' ? $unit : null, 'headcount' => (int) $request->input('headcount'),
            'insured_salary_fund' => $request->input('insured_salary_fund'), 'amount_due' => $request->input('amount_due'),
            'amount_paid' => $request->filled('amount_paid') ? $request->input('amount_paid') : null,
            'prior_balance' => $request->input('prior_balance'), 'late_interest' => $request->input('late_interest'),
            'note' => $request->filled('note') ? trim((string) $request->input('note')) : null,
        ];
    }

    /** Tên file hiển thị khi tải: bỏ đường dẫn và ký tự điều khiển. */
    private function safeName(string $name): string
    {
        $base = preg_replace('/[\x00-\x1F\x7F"\\\\\/:*?<>|]+/u', '_', basename(str_replace('\\', '/', $name)));

        return mb_substr(trim((string) $base) !== '' ? (string) $base : 'c12', 0, 200);
    }

    /** @param array{status: string, message: ?string, mismatches: array<int, mixed>} $result */
    private function message(string $prefix, array $result): string
    {
        return match ($result['status']) {
            'matched' => $prefix.' Số liệu khớp với danh sách đóng BHXH của hệ thống.',
            'mismatched' => $prefix.' Có '.count($result['mismatches']).' mục lệch so với hệ thống.',
            default => $prefix.' '.($result['message'] ?? ''),
        };
    }

    private function log(InsuranceC12Record $record, Request $request, string $event, array $extra): void
    {
        activity()->useLog('insurance')->performedOn($record)->causedBy($request->user())
            ->withProperties(['branch_id' => $record->branch_id, 'period_start' => $record->period_start->toDateString()] + $extra)->log($event);
    }
}
