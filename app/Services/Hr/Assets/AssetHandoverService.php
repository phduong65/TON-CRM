<?php

namespace App\Services\Hr\Assets;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetHandoverDocument;
use App\Models\Employee;
use App\Models\User;
use App\Services\Hr\HrAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssetHandoverService
{
    public function __construct(private readonly HrAccess $access) {}

    /**
     * Lập phiếu bàn giao (thử lại tối đa 3 lần khi MySQL báo deadlock 1213): khoá nhân viên rồi các tài sản theo id tăng dần (tránh deadlock), kiểm tra, ghi.
     *
     * @param  array<int, int|string>  $assetIds
     * @param  array{issued_on: string, condition_out?: ?string, note?: ?string}  $data
     */
    public function handover(User $actor, Employee $employee, array $assetIds, array $data): AssetHandoverDocument
    {
        return $this->runInTransaction(function () use ($actor, $employee, $assetIds, $data) {
            $emp = Employee::lockForUpdate()->findOrFail($employee->id);
            $this->access->employee($actor, $emp);
            if (! $emp->is_active) {
                throw ValidationException::withMessages(['employee_id' => 'Nhân viên đã nghỉ việc, không thể bàn giao thêm tài sản.']);
            }

            $ids = array_values(array_unique(array_map('intval', $assetIds)));
            sort($ids);
            $assets = Asset::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $open = AssetAssignment::query()->whereIn('asset_id', $ids)->whereNull('returned_on')->get(['id', 'asset_id', 'employee_id'])->groupBy('asset_id');

            $errors = [];
            if ($assets->count() !== count($ids)) {
                $errors[] = 'Có tài sản không tồn tại hoặc đã bị xoá.';
            }
            foreach ($assets as $asset) {
                $label = "{$asset->code} · {$asset->name}";
                $holders = $open->get($asset->id, collect());
                if (! $this->access->manages($actor, $asset->branch_id, 'assign-assets')) {
                    $errors[] = "{$label}: không thuộc phạm vi được bàn giao.";
                } elseif ((int) $asset->branch_id !== (int) $emp->branch_id && ! $actor->can('manage-hr-all-branches')) {
                    $errors[] = "{$label}: khác chi nhánh với nhân viên nhận.";
                } elseif (! in_array($asset->status, ['stock', 'in_use'], true)) {
                    $errors[] = "{$label}: đang ở trạng thái “{$asset->statusLabel()}”, không thể bàn giao.";
                } elseif (! $asset->isDigital() && $holders->isNotEmpty()) {
                    $errors[] = "{$label}: đang được giao cho người khác, cần thu hồi trước.";
                } elseif ($asset->isDigital() && $holders->contains('employee_id', $emp->id)) {
                    $errors[] = "{$label}: nhân viên này đã được cấp rồi.";
                } elseif ($asset->isDigital() && $holders->count() >= max(1, (int) $asset->seats)) {
                    $errors[] = "{$label}: đã dùng hết {$asset->seats} lượt cấp.";
                }
            }
            if ($errors) {
                throw ValidationException::withMessages(['asset_ids' => $errors]);
            }

            $emp->loadMissing(['position:id,name', 'team:id,name']);
            $document = $this->createDocument('handover', [
                'kind' => 'handover', 'employee_id' => $emp->id, 'branch_id' => $emp->branch_id,
                'issued_on' => $data['issued_on'], 'issued_by' => $actor->id, 'note' => $data['note'] ?? null,
                'employee_snapshot' => ['name' => $emp->name, 'code' => $emp->code, 'position' => $emp->position?->name, 'department' => $emp->team?->name],
            ]);
            foreach ($assets as $asset) {
                AssetAssignment::create([
                    'asset_id' => $asset->id, 'employee_id' => $emp->id, 'assigned_on' => $data['issued_on'],
                    'handover_document_id' => $document->id, 'condition_out' => $data['condition_out'] ?? $asset->condition,
                    'note' => $data['note'] ?? null, 'created_by' => $actor->id,
                ]);
                $asset->update(['status' => 'in_use']);
            }
            activity()->performedOn($document)->causedBy($actor)
                ->withProperties(['doc_no' => $document->doc_no, 'employee' => $emp->code, 'assets' => $assets->pluck('code')->all()])->log('asset_handover');

            return $document;
        });
    }

    /**
     * Lập phiếu thu hồi. Khi tài sản hết lượt giao mở thì chuyển sang $data['status_after'].
     *
     * @param  array<int, int|string>  $assignmentIds
     * @param  array{returned_on: string, condition_in?: ?string, status_after: string, note?: ?string}  $data
     */
    public function return(User $actor, Employee $employee, array $assignmentIds, array $data): AssetHandoverDocument
    {
        return $this->runInTransaction(function () use ($actor, $employee, $assignmentIds, $data) {
            $emp = Employee::withTrashed()->findOrFail($employee->id);
            $this->access->employee($actor, $emp, true); // NV đã xoá mềm vẫn phải thu hồi được tài sản

            $ids = array_values(array_unique(array_map('intval', $assignmentIds)));
            sort($ids);
            $assignments = AssetAssignment::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $assets = Asset::withTrashed()->whereIn('id', $assignments->pluck('asset_id')->unique()->sort()->values())->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $errors = [];
            if ($assignments->count() !== count($ids)) {
                $errors[] = 'Có lượt giao không tồn tại.';
            }
            foreach ($assignments as $assignment) {
                $asset = $assets->get($assignment->asset_id);
                $label = $asset ? "{$asset->code} · {$asset->name}" : "Lượt giao #{$assignment->id}";
                if ((int) $assignment->employee_id !== (int) $emp->id) {
                    $errors[] = "{$label}: không thuộc nhân viên này.";
                } elseif ($assignment->returned_on !== null) {
                    $errors[] = "{$label}: đã được thu hồi trước đó.";
                } elseif (! $asset || ! $this->access->manages($actor, $asset->branch_id, 'assign-assets')) {
                    $errors[] = "{$label}: không thuộc phạm vi được thu hồi.";
                } elseif ($assignment->assigned_on->gt($data['returned_on'])) {
                    $errors[] = "{$label}: ngày thu hồi trước ngày bàn giao ({$assignment->assigned_on->format('d/m/Y')}).";
                }
            }
            if ($errors) {
                throw ValidationException::withMessages(['assignment_ids' => $errors]);
            }

            $emp->loadMissing(['position:id,name', 'team:id,name']);
            $document = $this->createDocument('return', [
                'kind' => 'return', 'employee_id' => $emp->id, 'branch_id' => $emp->branch_id,
                'issued_on' => $data['returned_on'], 'issued_by' => $actor->id, 'note' => $data['note'] ?? null,
                'employee_snapshot' => ['name' => $emp->name, 'code' => $emp->code, 'position' => $emp->position?->name, 'department' => $emp->team?->name],
            ]);
            foreach ($assignments as $assignment) {
                $assignment->update([
                    'returned_on' => $data['returned_on'], 'condition_in' => $data['conditions'][$assignment->id] ?? $data['condition_in'] ?? null,
                    'return_percentage' => $data['percentages'][$assignment->id] ?? null,
                    'return_description' => $data['descriptions'][$assignment->id] ?? null,
                    'return_photo_path' => isset($data['photos'][$assignment->id]) ? $data['photos'][$assignment->id]->store('asset-returns', 'local') : null,
                    'return_document_id' => $document->id, 'returned_by' => $actor->id,
                ]);
            }
            foreach ($assets as $asset) {
                $stillOpen = AssetAssignment::query()->where('asset_id', $asset->id)->whereNull('returned_on')->exists();
                if (! $stillOpen && $asset->status === 'in_use') {
                    $asset->update(['status' => $data['status_after']]);
                }
            }
            activity()->performedOn($document)->causedBy($actor)
                ->withProperties(['doc_no' => $document->doc_no, 'employee' => $emp->code, 'assets' => $assets->pluck('code')->values()->all(), 'status_after' => $data['status_after']])->log('asset_return');

            return $document;
        });
    }

    /**
     * Giao dịch ngoài, thử lại tối đa 3 lần khi MySQL báo deadlock 1213 (hai phiếu đầu tháng cùng giữ gap lock).
     * Mỗi lần thử lại chạy lại cả callback sau rollback, nên không để lại phiếu/log của lần hỏng.
     *
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    protected function runInTransaction(\Closure $callback): mixed
    {
        return DB::transaction($callback, 3);
    }

    /**
     * Tạo phiếu với số phiếu kế tiếp. Phiếu đầu tháng chưa có dòng để khoá nên hai giao dịch đồng thời có thể
     * lấy cùng số: unique index chặn, ta thử lại (mỗi lần trong savepoint) tối đa 3 lần.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createDocument(string $kind, array $attributes): AssetHandoverDocument
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn () => AssetHandoverDocument::create(['doc_no' => $this->nextDocNo($kind)] + $attributes));
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Số phiếu kế tiếp trong tháng: BG|TH-YYYYMM-####. Phải gọi BÊN TRONG transaction; unique index là lớp chặn cuối.
     */
    public function nextDocNo(string $kind): string
    {
        $prefix = ($kind === 'return' ? 'TH' : 'BG').'-'.now()->format('Ym').'-';
        $last = AssetHandoverDocument::query()->where('doc_no', 'like', $prefix.'%')->orderByDesc('doc_no')->lockForUpdate()->value('doc_no');
        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
