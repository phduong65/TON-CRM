<?php

namespace App\Services\Hr\Payroll;

use App\Events\PayrollPeriodLocked;
use App\Events\PayrollPeriodReopened;
use App\Models\Branch;
use App\Models\PayrollBranchSetting;
use App\Models\PayrollLine;
use App\Models\PayrollLineItem;
use App\Models\PayrollLineOverride;
use App\Models\PayrollParameter;
use App\Models\PayrollPayoutBatch;
use App\Models\PayrollPeriod;
use App\Models\PayrollPeriodEvent;
use App\Models\PayrollStaffingLine;
use App\Models\PayrollStaffingSheet;
use App\Models\TimesheetConfirmation;
use App\Models\User;
use App\Services\Hr\Payroll\Calculation\PayrollCalculator;
use App\Services\Hr\Payroll\Calculation\PayrollInput;
use App\Services\Hr\Payroll\Calculation\PayrollResult;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Kỳ lương: tạo, tính, sửa tay, chốt, duyệt, mở lại.
 *
 * BẤT BIẾN: chỉ kỳ "open" được gọi PayrollCalculator. Từ "locked" trở đi mọi số hiển thị/xuất lấy từ cột đã lưu
 * và ảnh chụp đầu vào (snapshot), nên sửa hợp đồng, cơ cấu hay tham số sau khi chốt KHÔNG làm đổi số.
 * Mô tả nhật ký không chứa số tiền (số cũ/mới nằm trong properties).
 */
class PayrollPeriodService
{
    /** Khoá ngày công chuẩn hoá cho ghi đè. */
    private const DAY_FIELDS = ['paid_days', 'worked_days'];

    private const HOUR_FIELDS = ['ot_hours_normal', 'ot_hours_rest', 'ot_hours_holiday', 'night_hours'];

    public function __construct(
        private readonly PayrollParameterResolver $resolver,
        private readonly PayrollComponentCatalog $catalog,
        private readonly PayrollAttendanceSource $source,
        private readonly PayrollCalculator $calculator,
    ) {}

    // ---------------------------------------------------------------- tạo, xoá

    public function create(Branch $branch, CarbonInterface $month, User $actor): PayrollPeriod
    {
        $start = CarbonImmutable::parse($month)->startOfMonth();

        return DB::transaction(function () use ($branch, $start, $actor) {
            $sheet = PayrollStaffingSheet::query()->where('branch_id', $branch->id)->whereDate('period_start', $start->toDateString())->first();
            if (! $sheet || ! $sheet->isApproved()) {
                throw ValidationException::withMessages(['period_start' => 'Cơ cấu nhân sự tháng '.$start->format('m/Y').' của chi nhánh này chưa được duyệt, chưa thể lập bảng lương.']);
            }
            if (PayrollPeriod::query()->where('branch_id', $branch->id)->whereDate('period_start', $start->toDateString())->exists()) {
                throw ValidationException::withMessages(['period_start' => 'Chi nhánh đã có bảng lương tháng '.$start->format('m/Y').'.']);
            }
            $period = PayrollPeriod::create([
                'branch_id' => $branch->id, 'period_start' => $start->toDateString(), 'period_end' => $start->endOfMonth()->toDateString(),
                'staffing_sheet_id' => $sheet->id, 'status' => 'open', 'created_by' => $actor->id,
            ]);
            $this->event($period, 'created', null, 'open', $actor);
            $this->log($period, $actor, 'created_payroll_period');

            return $period;
        });
    }

    public function destroy(PayrollPeriod $period, User $actor): void
    {
        DB::transaction(function () use ($period, $actor) {
            $locked = $this->lockOpen($period);
            if ($locked->payslips()->exists()) {
                throw ValidationException::withMessages(['status' => 'Kỳ lương đã có phiếu lương, không xoá được.']);
            }
            if (PayrollPayoutBatch::query()->where('period_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['status' => 'Kỳ lương đã có bảng chi lương, không xoá được.']);
            }
            $this->log($locked, $actor, 'deleted_payroll_period');
            $locked->delete();
        });
    }

    // ---------------------------------------------------------------- tính

    /**
     * Tính (lại) toàn bộ dòng lương từ cơ cấu đã duyệt + chấm công + tham số. Giữ khoản nhập tay và ghi đè.
     *
     * @return array{lines: int, added: int, removed: int}
     */
    public function calculate(PayrollPeriod $period, User $actor): array
    {
        return DB::transaction(function () use ($period, $actor) {
            $locked = $this->lockOpen($period);
            $sheet = PayrollStaffingSheet::query()->findOrFail($locked->staffing_sheet_id);
            if (! $sheet->isApproved()) {
                throw ValidationException::withMessages(['status' => 'Cơ cấu nhân sự của tháng này đang là bản nháp. Hãy duyệt lại cơ cấu rồi tính lương.']);
            }
            $branchId = (int) $locked->branch_id;
            $start = $locked->period_start->toDateString();
            $setting = PayrollBranchSetting::forBranch($branchId);

            $resolved = $this->resolver->resolveAvailable(array_keys(config('payroll.parameters', [])), $branchId, $start);
            $paramValues = [];
            $versions = [];
            foreach ($resolved as $key => $p) {
                $paramValues[$key] = $p->value;
                $versions[$key] = ['id' => $p->versionId, 'value' => $p->value, 'verified' => $p->verified, 'effective_from' => $p->effectiveFrom, 'branch_id' => $p->branchId, 'used' => false];
            }

            $staffing = $sheet->lines()->with('employee')->get();
            $attendance = $this->source->forPeriod($locked, $staffing->pluck('employee_id')->all());
            $components = $this->catalog->forBranch($branchId, false);
            $existing = $locked->lines()->with(['items', 'overrides'])->get()->keyBy('employee_id');

            $added = 0;
            $used = [];
            foreach ($staffing as $sl) {
                $summary = $attendance[(int) $sl->employee_id] ?? AttendanceSummary::empty();
                $line = $existing->get($sl->employee_id);
                $base = $this->buildBaseInput($locked, $sl, $summary, $components, $setting);
                $state = $this->stateOf($line);

                $effective = $this->applyState($base, $paramValues, $state['overrides'], $state['manual'], $components);
                $result = $this->run($effective, $sl);

                $isNew = $line === null;
                $line ??= new PayrollLine(['period_id' => $locked->id, 'employee_id' => $sl->employee_id]);
                $this->fillIdentity($line, $sl, $locked);
                $line->staffing_line_id = $sl->id;
                $line->snapshot = $this->snapshotOf($base, $result, $sl);
                $line->attendance_snapshot = $summary->toArray();
                $this->storeResult($line, $result, null);
                if ($state['overrides']->isNotEmpty()) {
                    $auto = $this->run($this->applyState($base, $paramValues, collect(), $state['manual'], $components), $sl);
                    $this->refreshOverrideAutoValues($line, $auto, $base);
                }
                $added += $isNew ? 1 : 0;
                $used = array_merge($used, $result->used_params);
            }

            $keepIds = $staffing->pluck('employee_id')->all();
            $removed = $locked->lines()->whereNotIn('employee_id', $keepIds)->count();
            $locked->lines()->whereNotIn('employee_id', $keepIds)->delete();

            foreach (array_unique($used) as $key) {
                if (isset($versions[$key])) {
                    $versions[$key]['used'] = true;
                }
            }
            $locked->parameter_versions = $versions;
            $locked->calculated_at = now();
            $locked->calculated_by = $actor->id;
            $locked->calculator_version = PayrollCalculator::VERSION;
            $locked->uses_unverified_parameters = collect($versions)->contains(fn ($v) => $v['used'] && ! $v['verified']);
            $locked->save();
            $this->refreshTotals($locked);

            $stats = ['lines' => $staffing->count(), 'added' => $added, 'removed' => $removed];
            $this->event($locked, 'calculated', 'open', 'open', $actor);
            $this->log($locked, $actor, 'calculated_payroll_period', $stats);

            return $stats;
        });
    }

    // ---------------------------------------------------------------- sửa tay

    /** Nhập/sửa tay số tiền một khoản của dòng lương (mặc định tính lại các số phụ thuộc). */
    public function overrideItem(PayrollLine $line, string $code, int $amount, ?string $note, User $actor): PayrollLine
    {
        return DB::transaction(function () use ($line, $code, $amount, $note, $actor) {
            [$period, $record] = $this->lockLineForEdit($line, $actor);
            $note = $note !== null ? trim($note) : null;
            $base = $this->baseInputOf($record);
            $components = $this->catalog->forBranch((int) $period->branch_id, false);
            $config = collect($base->items)->firstWhere('code', $code);
            $component = $components->get($code);
            if (! $config && ! $component) {
                throw ValidationException::withMessages(['code' => 'Khoản lương không tồn tại trong danh mục.']);
            }
            $group = $config['group'] ?? $component->group;
            if ($group === 'deduction' && ($note === null || $note === '')) {
                throw ValidationException::withMessages(['note' => 'Khoản khấu trừ bắt buộc ghi chú lý do.']);
            }
            if ($amount < 0 || $amount > Money::MAX) {
                throw ValidationException::withMessages(['amount' => 'Số tiền không hợp lệ.']);
            }
            $oldItem = $record->items->firstWhere('code', $code);
            $old = $oldItem?->money();

            PayrollLineItem::query()->updateOrCreate(['line_id' => $record->id, 'code' => $code], [
                'component_id' => $component?->id ?? ($config['component_id'] ?? null), 'name' => $config['name'] ?? $component->name, 'group' => $group,
                'amount' => $amount, 'is_manual' => true, 'note' => $note !== '' ? $note : null, 'updated_by' => $actor->id,
            ]);
            $this->recompute($period, $record, $actor);
            $this->log($period, $actor, 'overrode_payroll_item', ['line_id' => $record->id, 'employee_id' => $record->employee_id, 'code' => $code,
                'old' => $old, 'new' => $amount, 'note' => $note]);

            return $record->refresh();
        });
    }

    /** Ghi đè một trường đầu vào (ngày công, giờ, lương đóng BH, người phụ thuộc, % KPI), bắt buộc lý do. */
    public function overrideField(PayrollLine $line, string $field, string|int|float $value, string $reason, User $actor): PayrollLine
    {
        return DB::transaction(function () use ($line, $field, $value, $reason, $actor) {
            [$period, $record] = $this->lockLineForEdit($line, $actor);
            if (! array_key_exists($field, PayrollLine::OVERRIDABLE)) {
                throw ValidationException::withMessages(['field' => 'Trường không được phép ghi đè.']);
            }
            $reason = trim($reason);
            if ($reason === '') {
                throw ValidationException::withMessages(['reason' => 'Bắt buộc nhập lý do ghi đè.']);
            }
            $manual = $this->normalizeOverride($field, $value);
            $previous = $record->overrides->firstWhere('field', $field);
            $oldValue = $previous?->manual_value ?? $this->effectiveField($record, $field);

            PayrollLineOverride::query()->updateOrCreate(['line_id' => $record->id, 'field' => $field], [
                'manual_value' => $manual, 'reason' => mb_substr($reason, 0, 500), 'user_id' => $actor->id,
            ]);
            $this->recompute($period, $record, $actor, refreshAuto: true);
            $this->log($period, $actor, 'overrode_payroll_field', ['line_id' => $record->id, 'employee_id' => $record->employee_id, 'field' => $field,
                'old' => $oldValue, 'new' => $manual, 'reason' => $reason]);

            return $record->refresh();
        });
    }

    public function clearOverride(PayrollLine $line, string $field, User $actor): PayrollLine
    {
        return DB::transaction(function () use ($line, $field, $actor) {
            [$period, $record] = $this->lockLineForEdit($line, $actor);
            $row = $record->overrides->firstWhere('field', $field);
            if (! $row) {
                throw ValidationException::withMessages(['field' => 'Trường này chưa được ghi đè.']);
            }
            $old = $row->manual_value;
            $row->delete();
            $this->recompute($period, $record, $actor, refreshAuto: true);
            $this->log($period, $actor, 'cleared_payroll_override', ['line_id' => $record->id, 'employee_id' => $record->employee_id, 'field' => $field, 'old' => $old]);

            return $record->refresh();
        });
    }

    /** Gỡ khoản nhập tay: khoản quay về giá trị tự tính. */
    public function clearItem(PayrollLine $line, string $code, User $actor): PayrollLine
    {
        return DB::transaction(function () use ($line, $code, $actor) {
            [$period, $record] = $this->lockLineForEdit($line, $actor);
            $item = $record->items->firstWhere('code', $code);
            if (! $item || ! $item->is_manual) {
                throw ValidationException::withMessages(['code' => 'Khoản này không phải nhập tay.']);
            }
            $old = $item->money();
            $item->update(['is_manual' => false, 'note' => null]);
            $this->recompute($period, $record, $actor);
            $this->log($period, $actor, 'cleared_payroll_item', ['line_id' => $record->id, 'employee_id' => $record->employee_id, 'code' => $code, 'old' => $old]);

            return $record->refresh();
        });
    }

    // ---------------------------------------------------------------- chốt, duyệt, mở lại

    /**
     * Điều kiện chốt hiện tại.
     *
     * @return array{blockers: array<int, string>, unverified: array<string, array<string, mixed>>, stale: bool, checks: array<int, array{label: string, ok: bool, detail: ?string}>}
     */
    public function readiness(PayrollPeriod $period): array
    {
        $checks = [];
        $blockers = [];
        $add = function (string $label, bool $ok, ?string $detail = null) use (&$checks, &$blockers) {
            $checks[] = ['label' => $label, 'ok' => $ok, 'detail' => $detail];
            if (! $ok) {
                $blockers[] = $detail ?? $label;
            }
        };

        $lines = $period->lines()->get(['id', 'employee_id', 'employee_code', 'net', 'warnings']);
        $add('Đã tính lương và có ít nhất một nhân viên', $period->calculated_at !== null && $lines->isNotEmpty(),
            $period->calculated_at === null ? 'Chưa tính lương cho kỳ này.' : ($lines->isEmpty() ? 'Kỳ lương chưa có nhân viên nào.' : null));
        $stale = $period->calculated_at !== null && $this->needsRecalculation($period);
        $add('Dữ liệu tính còn mới (cơ cấu, tham số không đổi sau lần tính cuối)', ! $stale, $stale ? 'Cơ cấu nhân sự hoặc tham số đã thay đổi sau lần tính cuối, cần tính lại.' : null);
        $negative = $lines->filter(fn (PayrollLine $l) => $l->hasBlockingWarning() || $l->money('net') < 0);
        $add('Không có dòng thực lĩnh âm', $negative->isEmpty(), $negative->isEmpty() ? null : 'Có '.$negative->count().' dòng thực lĩnh âm: '.$negative->pluck('employee_code')->take(8)->implode(', ').'.');

        $setting = PayrollBranchSetting::forBranch((int) $period->branch_id);
        if ($setting->require_timesheet_confirmation) {
            $confirmed = TimesheetConfirmation::query()->whereIn('employee_id', $lines->pluck('employee_id'))
                ->where('month', (int) $period->period_start->format('n'))->where('year', (int) $period->period_start->format('Y'))
                ->where('status', 'confirmed')->pluck('employee_id');
            $missing = $lines->whereNotIn('employee_id', $confirmed);
            $add('Mọi nhân viên đã xác nhận bảng công', $missing->isEmpty(), $missing->isEmpty() ? null : $missing->count().' nhân viên chưa xác nhận bảng công: '.$missing->pluck('employee_code')->take(8)->implode(', ').'.');
        }

        return ['blockers' => $blockers, 'unverified' => $this->unverifiedUsed($period), 'stale' => $stale, 'checks' => $checks];
    }

    /**
     * Tham số kỳ đã dùng mà phiên bản hiện chưa được xác nhận (đọc trạng thái hiện tại trong DB).
     *
     * @return array<string, array<string, mixed>>
     */
    public function unverifiedUsed(PayrollPeriod $period): array
    {
        $usedIds = [];
        foreach ($period->parameter_versions ?? [] as $key => $row) {
            if (! empty($row['used'])) {
                $usedIds[$key] = (int) $row['id'];
            }
        }
        if ($usedIds === []) {
            return [];
        }
        $rows = PayrollParameter::query()->whereIn('id', array_values($usedIds))->whereNull('verified_at')->get(['id', 'key', 'effective_from', 'branch_id'])->keyBy('id');
        $out = [];
        foreach ($usedIds as $key => $id) {
            if ($row = $rows->get($id)) {
                $out[$key] = ['id' => $id, 'effective_from' => $row->effective_from->toDateString(), 'branch_id' => $row->branch_id];
            }
        }

        return $out;
    }

    public function needsRecalculation(PayrollPeriod $period): bool
    {
        if ($period->calculated_at === null) {
            return true;
        }
        $sheet = PayrollStaffingSheet::query()->find($period->staffing_sheet_id);
        if (! $sheet || ! $sheet->isApproved() || $sheet->updated_at->gt($period->calculated_at)) {
            return true;
        }
        $current = $this->resolver->resolveAvailable(array_keys(config('payroll.parameters', [])), (int) $period->branch_id, $period->period_start->toDateString());
        $stored = $period->parameter_versions ?? [];
        if (count($current) !== count($stored)) {
            return true;
        }
        foreach ($current as $key => $p) {
            // Cùng id nhưng giá trị bị sửa (PayrollParameterService::update sửa tại chỗ) cũng là đã đổi.
            if (! isset($stored[$key]) || (int) $stored[$key]['id'] !== $p->versionId || $this->valueHash($stored[$key]['value'] ?? null) !== $this->valueHash($p->value)) {
                return true;
            }
        }

        // Cài đặt chi nhánh và danh mục khoản lương đổi sau lần tính cuối.
        $settingChanged = PayrollBranchSetting::query()->where('branch_id', $period->branch_id)->where('updated_at', '>', $period->calculated_at)->exists();
        $componentChanged = \App\Models\PayrollComponent::withTrashed()->whereIn('branch_key', [0, (int) $period->branch_id])->where('updated_at', '>', $period->calculated_at)->exists();

        return $settingChanged || $componentChanged;
    }

    private function valueHash(mixed $value): string
    {
        return md5((string) json_encode($value));
    }

    public function lock(PayrollPeriod $period, User $actor, bool $acknowledgeUnverified = false): void
    {
        $locked = DB::transaction(function () use ($period, $actor, $acknowledgeUnverified) {
            $p = $this->lockOpen($period);
            $ready = $this->readiness($p);
            if ($ready['blockers'] !== []) {
                throw ValidationException::withMessages(['status' => $ready['blockers']]);
            }
            $unverified = $ready['unverified'];
            if ($unverified !== [] && ! $acknowledgeUnverified) {
                throw ValidationException::withMessages(['acknowledge_unverified' => 'Còn '.count($unverified).' tham số chưa được xác nhận. Hãy tick xác nhận chấp nhận rủi ro để chốt.']);
            }
            $p->update([
                'status' => 'locked', 'locked_at' => now(), 'locked_by' => $actor->id,
                'uses_unverified_parameters' => $unverified !== [], 'unverified_acknowledged_by' => $unverified !== [] ? $actor->id : null,
            ]);
            $ids = collect($p->parameter_versions ?? [])->filter(fn ($r) => ! empty($r['used']))->pluck('id')->all();
            PayrollParameter::query()->whereIn('id', $ids)->whereNull('locked_at')->update(['locked_at' => now()]);
            $this->refreshTotals($p);
            $this->event($p, 'locked', 'open', 'locked', $actor);
            $this->log($p, $actor, 'locked_payroll_period', ['unverified_acknowledged' => $unverified !== []]);

            return $p;
        });
        PayrollPeriodLocked::dispatch($locked, $actor);
    }

    public function approve(PayrollPeriod $period, User $actor): void
    {
        DB::transaction(function () use ($period, $actor) {
            $p = PayrollPeriod::query()->lockForUpdate()->findOrFail($period->id);
            if (! $p->isLocked()) {
                throw ValidationException::withMessages(['status' => 'Chỉ duyệt được bảng lương đã chốt và chưa duyệt.']);
            }
            $setting = PayrollBranchSetting::forBranch((int) $p->branch_id);
            if ($setting->require_separate_approver && (int) $p->locked_by === (int) $actor->id) {
                throw ValidationException::withMessages(['status' => 'Người duyệt phải khác người chốt bảng lương.']);
            }
            $unverified = $this->unverifiedUsed($p);
            if ($unverified !== []) {
                throw ValidationException::withMessages(['status' => 'Còn '.count($unverified).' tham số chưa được xác nhận nên chưa thể duyệt. Quản trị viên cần xác nhận tham số trước.']);
            }
            $p->update(['status' => 'approved', 'approved_at' => now(), 'approved_by' => $actor->id]);
            $this->event($p, 'approved', 'locked', 'approved', $actor);
            $this->log($p, $actor, 'approved_payroll_period');
        });
    }

    public function reopen(PayrollPeriod $period, User $actor, string $reason): void
    {
        $reopened = DB::transaction(function () use ($period, $actor, $reason) {
            $p = PayrollPeriod::query()->lockForUpdate()->findOrFail($period->id);
            if ($p->status === 'open') {
                throw ValidationException::withMessages(['reason' => 'Bảng lương đang mở, không cần mở lại.']);
            }
            if ($p->status === 'paid') {
                throw ValidationException::withMessages(['reason' => 'Bảng lương đã chi trả, không thể mở lại.']);
            }
            // Thứ tự khoá thống nhất KỲ -> LÔ: khoá mọi lô của kỳ rồi mới kiểm trạng thái (không dùng exists() không khoá).
            $batches = PayrollPayoutBatch::query()->where('period_id', $p->id)->orderBy('id')->lockForUpdate()->get();
            if ($batches->whereIn('status', ['exported', 'paid'])->isNotEmpty()) {
                throw ValidationException::withMessages(['reason' => 'Đã có bảng chi lương đã xuất file hoặc đã chi cho kỳ này, không thể mở lại. Hãy huỷ bảng chi đã xuất (nếu ngân hàng chưa xử lý) trước.']);
            }
            $reason = mb_substr(trim($reason), 0, 500);
            $from = $p->status;
            // Lô chi nháp không còn đúng khi tính lại: huỷ để nhả các dòng lương (lô đã xuất/đã chi đã chặn ở trên).
            app(PayoutService::class)->voidDraftBatches($p, $actor, 'Bảng lương được mở lại.');
            $this->event($p, 'reopened', $from, 'open', $actor, $reason, $p->totals);
            $p->payslips()->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $p->update([
                'status' => 'open', 'locked_at' => null, 'locked_by' => null, 'approved_at' => null, 'approved_by' => null,
                'unverified_acknowledged_by' => null, 'calculated_at' => null, 'reopened_count' => $p->reopened_count + 1,
            ]);
            $this->log($p, $actor, 'reopened_payroll_period', ['reason' => $reason, 'from' => $from]);

            return [$p, $reason];
        }, 3);
        PayrollPeriodReopened::dispatch($reopened[0], $actor, $reopened[1]);
    }

    /** Dành cho bảng chi lương (6d): đánh dấu đã chi trả. */
    public function markPaid(PayrollPeriod $period, User $actor): void
    {
        DB::transaction(function () use ($period, $actor) {
            $p = PayrollPeriod::query()->lockForUpdate()->findOrFail($period->id);
            if (! $p->isApproved()) {
                throw ValidationException::withMessages(['status' => 'Chỉ đánh dấu chi trả cho bảng lương đã duyệt.']);
            }
            $p->update(['status' => 'paid', 'paid_at' => now()]);
            $this->event($p, 'paid', 'approved', 'paid', $actor);
            $this->log($p, $actor, 'paid_payroll_period');
        });
    }

    // ---------------------------------------------------------------- tổng hợp

    /** Tính lại tổng kỳ từ các dòng (1 query gộp). */
    public function refreshTotals(PayrollPeriod $period): array
    {
        $columns = ['base_pay', 'ot_pay', 'night_pay', 'allowance_total', 'kpi', 'bonus', 'gross', 'exempt_income', 'taxable_income', 'insurance_employee', 'pit',
            'deductions_after_tax', 'net', 'insurance_employer', 'union_fund', 'total_cost'];
        $select = 'COUNT(*) as headcount, '.collect($columns)->map(fn ($c) => "COALESCE(SUM({$c}), 0) as {$c}")->implode(', ');
        $row = PayrollLine::query()->where('period_id', $period->id)->selectRaw($select)->first();
        $totals = ['headcount' => (int) $row->headcount];
        foreach ($columns as $c) {
            $totals[$c] = (int) round((float) $row->{$c});
        }
        $period->totals = $totals;
        $period->save();

        return $totals;
    }

    // ---------------------------------------------------------------- nội bộ: dựng đầu vào

    /** Đầu vào gốc (chưa áp ghi đè và khoản nhập tay), có tham số rỗng. */
    private function buildBaseInput(PayrollPeriod $period, PayrollStaffingLine $sl, AttendanceSummary $att, Collection $components, PayrollBranchSetting $setting): PayrollInput
    {
        $employee = $sl->employee;
        $start = CarbonImmutable::parse($period->period_start->toDateString());
        $end = CarbonImmutable::parse($period->period_end->toDateString());
        $from = $employee?->joined_at && $employee->joined_at->gt($start) ? CarbonImmutable::parse($employee->joined_at->toDateString()) : $start;
        $to = $employee?->resigned_on && $employee->resigned_on->lt($end) ? CarbonImmutable::parse($employee->resigned_on->toDateString()) : $end;
        $employmentDays = $to->gte($from) ? (int) $from->diffInDays($to) + 1 : 0;

        return new PayrollInput(
            branchId: (int) $period->branch_id, periodStart: $start->toDateString(), payBasis: (string) $sl->pay_basis,
            baseSalary: Money::fromDecimal((string) $sl->base_salary), hourlyRate: Money::fromDecimal((string) ($sl->hourly_rate ?? 0)),
            performanceSalary: Money::fromDecimal((string) $sl->performance_salary), insuredSalary: Money::fromDecimal((string) $sl->insured_salary),
            isInsured: (bool) $sl->is_insured, pitMethod: (string) $sl->pit_method, hasCommitment08: (bool) $sl->has_commitment_08,
            dependentsCount: (int) $sl->dependents_count, wageRegion: $setting->wage_region ?: null, standardDays: $att->standardDays,
            standardHours: $this->standardHours($setting), employmentDays: $employmentDays, calendarDays: $start->daysInMonth,
            nightPremiumEnabled: (bool) $setting->night_premium_enabled, kpiPct: '100', attendance: $att->toInputArray(),
            items: $this->itemConfigs($sl, $att, $components), params: [],
        );
    }

    /** @return array<int, array<string, mixed>> */
    private function itemConfigs(PayrollStaffingLine $sl, AttendanceSummary $att, Collection $components): array
    {
        $items = [];
        $byId = $components->keyBy('id');
        foreach ($sl->allowances ?? [] as $a) {
            $component = ! empty($a['component_id']) ? $byId->get($a['component_id']) : $components->get($a['code'] ?? '');
            $code = (string) $a['code'];
            while (isset($items[$code])) {
                $code .= '-2';
            }
            $items[$code] = PayrollCalculator::normalizeItem([
                'code' => $code, 'name' => $a['name'] ?? $code, 'group' => $component?->group ?? 'allowance', 'calc_type' => $a['calc_type'] ?? 'fixed_monthly',
                'day_basis' => $a['day_basis'] ?? 'worked', 'amount' => (int) ($a['amount'] ?? 0), 'rate' => $a['rate'] ?? ($component?->rate !== null ? (string) $component->rate : null),
                'attendance_threshold_pct' => $component?->attendance_threshold_pct !== null ? (string) $component->attendance_threshold_pct : null,
                'prorate_partial_month' => $component?->prorate_partial_month ?? true, 'is_taxable' => $a['is_taxable'] ?? true,
                'tax_exempt_cap' => $a['tax_exempt_cap'] ?? null, 'counts_for_insurance' => $a['counts_for_insurance'] ?? false,
                'show_on_payslip' => $component?->show_on_payslip ?? true, 'component_id' => $a['component_id'] ?? $component?->id,
            ]);
        }

        if (Money::fromDecimal((string) $sl->performance_salary) > 0) {
            $kpi = $components->get('kpi');
            $items['kpi'] = PayrollCalculator::normalizeItem($this->componentConfig($kpi, 'kpi', 'Thưởng KPI', 'kpi', 'prorated') + [
                'amount' => Money::fromDecimal((string) $sl->performance_salary), 'is_kpi_base' => true, 'is_taxable' => true,
            ]);
        }
        $holidayBonus = $att->holidayBonus;
        if ($holidayBonus > 0) {
            $items['holiday_bonus'] = PayrollCalculator::normalizeItem($this->componentConfig($components->get('holiday_bonus'), 'holiday_bonus', 'Thưởng lễ, tết', 'bonus', 'manual_monthly') + [
                'amount' => $holidayBonus, 'calc_type' => 'manual_monthly', 'is_taxable' => true,
            ]);
        }

        return array_values($items);
    }

    /** @return array<string, mixed> */
    private function componentConfig(?\App\Models\PayrollComponent $c, string $code, string $name, string $group, string $calc): array
    {
        return [
            'code' => $code, 'name' => $c?->name ?? $name, 'group' => $c?->group ?? $group, 'calc_type' => $c?->calc_type ?? $calc, 'day_basis' => $c?->day_basis ?? 'worked',
            'rate' => $c?->rate !== null ? (string) $c->rate : null, 'attendance_threshold_pct' => $c?->attendance_threshold_pct !== null ? (string) $c->attendance_threshold_pct : null,
            'prorate_partial_month' => $c?->prorate_partial_month ?? true, 'is_taxable' => true, 'tax_exempt_cap' => null,
            'counts_for_insurance' => false, 'show_on_payslip' => $c?->show_on_payslip ?? true, 'component_id' => $c?->id,
        ];
    }

    /** @return array{overrides: Collection<string, string>, manual: Collection<string, PayrollLineItem>} */
    private function stateOf(?PayrollLine $line): array
    {
        if (! $line) {
            return ['overrides' => collect(), 'manual' => collect()];
        }

        return [
            'overrides' => $line->overrides->pluck('manual_value', 'field'),
            'manual' => $line->items->where('is_manual', true)->keyBy('code'),
        ];
    }

    /**
     * Áp ghi đè và khoản nhập tay lên đầu vào gốc, nạp tham số.
     *
     * @param array<string, mixed> $params
     * @param Collection<string, string> $overrides
     * @param Collection<string, PayrollLineItem> $manual
     */
    private function applyState(PayrollInput $base, array $params, Collection $overrides, Collection $manual, Collection $components): PayrollInput
    {
        $att = $base->attendance;
        $changes = ['params' => $params];
        foreach ($overrides as $field => $value) {
            switch ($field) {
                case 'paid_days': $att['override_paid_days'] = (string) $value; break;
                case 'worked_days': $att['override_worked_days'] = (string) $value; break;
                case 'insured_salary': $changes['insured_salary'] = (int) $value; break;
                case 'dependents_count': $changes['dependents_count'] = (int) $value; break;
                case 'kpi_pct': $changes['kpi_pct'] = (string) $value; break;
                default: $att[$field] = (string) $value; // ot_hours_*, night_hours
            }
        }
        $items = $base->items;
        foreach ($manual as $code => $row) {
            $index = collect($items)->search(fn ($i) => $i['code'] === $code);
            if ($index === false) {
                $c = $components->get($code);
                $items[] = PayrollCalculator::normalizeItem($this->componentConfig($c, $code, $row->name, $row->group, 'manual_monthly') + ['amount' => 0, 'name' => $row->name, 'group' => $row->group]);
                $index = count($items) - 1;
            }
            $items[$index]['manual_amount'] = $row->money();
            $items[$index]['note'] = $row->note;
        }
        $changes['attendance'] = $att;
        $changes['items'] = array_values($items);

        return $base->with($changes);
    }

    private function run(PayrollInput $input, PayrollStaffingLine|PayrollLine $for): PayrollResult
    {
        try {
            return $this->calculator->calculate($input);
        } catch (\OverflowException|\InvalidArgumentException $e) {
            $label = $for instanceof PayrollStaffingLine ? ($for->employee?->code ?? '#'.$for->employee_id) : $for->employee_code;
            throw new \DomainException("Số liệu của nhân viên {$label} vượt giới hạn tính toán hoặc không hợp lệ: {$e->getMessage()}", 0, $e);
        }
    }

    // ---------------------------------------------------------------- nội bộ: lưu, tính lại một dòng

    /** @return array<string, mixed> */
    private function snapshotOf(PayrollInput $base, PayrollResult $result, PayrollStaffingLine $sl): array
    {
        $input = $base->toArray();
        unset($input['params']);

        return ['input' => $input, 'staffing_line_id' => $sl->id, 'calculator_version' => PayrollCalculator::VERSION, 'used_params' => $result->used_params];
    }

    private function fillIdentity(PayrollLine $line, PayrollStaffingLine $sl, PayrollPeriod $period): void
    {
        $line->fill([
            'branch_id' => $period->branch_id, 'contract_id' => $sl->contract_id, 'employee_code' => $sl->employee?->code, 'employee_name' => $sl->employee?->name,
            'team_name' => $sl->team_name, 'position_title' => $sl->position_title, 'contract_type' => $sl->contract_type, 'pay_basis' => $sl->pay_basis,
        ]);
    }

    /** Ghi kết quả vào cột và đồng bộ các khoản. */
    private function storeResult(PayrollLine $line, PayrollResult $r, ?User $actor): void
    {
        $line->fill(collect($r->toArray())->except(['items', 'used_params', 'calculator_version', 'warnings'])->all());
        $line->warnings = $r->warnings;
        $line->has_manual = collect($r->items())->contains(fn ($i) => $i['is_manual']);
        $line->save();
        $line->loadMissing('items');

        $existing = $line->items->keyBy('code');
        $codes = [];
        foreach ($r->items() as $item) {
            $codes[] = $item['code'];
            $row = $existing->get($item['code']) ?? new PayrollLineItem(['line_id' => $line->id, 'code' => $item['code']]);
            $row->fill([
                'component_id' => $item['component_id'], 'name' => $item['name'], 'group' => $item['group'], 'amount' => $item['amount'],
                'taxable_amount' => $item['taxable_amount'], 'exempt_amount' => $item['exempt_amount'], 'auto_amount' => $item['auto_amount'],
                'is_manual' => $item['is_manual'], 'note' => $item['is_manual'] ? $item['note'] : null,
            ]);
            if ($item['is_manual'] && $actor && ! $row->exists) {
                $row->updated_by = $actor->id;
            }
            $row->save();
        }
        $line->items()->whereNotIn('code', $codes)->delete();
        $line->unsetRelation('items');
        $line->load('items');
        $line->has_manual = $line->has_manual || $line->overrides()->exists();
        $line->save();
    }

    /** Cập nhật auto_value của các ghi đè theo giá trị tự tính mới (không ghi đè). */
    private function refreshOverrideAutoValues(PayrollLine $line, PayrollResult $auto, PayrollInput $base): void
    {
        foreach ($line->overrides()->get() as $row) {
            $row->update(['auto_value' => $this->autoValue($row->field, $auto, $base)]);
        }
    }

    private function autoValue(string $field, PayrollResult $auto, PayrollInput $base): string
    {
        return match ($field) {
            'insured_salary' => (string) $base->insuredSalary,
            'dependents_count' => (string) $base->dependentsCount,
            'kpi_pct' => '100.00',
            default => (string) $auto->{$field},
        };
    }

    /** @return array{0: PayrollPeriod, 1: PayrollLine} kỳ đã khoá mở + dòng đã nạp quan hệ */
    private function lockLineForEdit(PayrollLine $line, User $actor): array
    {
        $period = $this->lockOpen(PayrollPeriod::query()->findOrFail($line->period_id));
        $record = PayrollLine::query()->with(['items', 'overrides'])->where('period_id', $period->id)->lockForUpdate()->findOrFail($line->id);
        abort_if($actor->employee && (int) $record->employee_id === (int) $actor->employee->id, 403, 'Không được sửa dòng lương của chính mình.');

        return [$period, $record];
    }

    /** Tính lại một dòng từ ảnh chụp đầu vào + ghi đè + khoản nhập tay (không đọc lại hợp đồng, chấm công). */
    private function recompute(PayrollPeriod $period, PayrollLine $line, User $actor, bool $refreshAuto = false): void
    {
        $line->load(['items', 'overrides']);
        $snapshot = $line->snapshot ?? [];
        abort_unless(isset($snapshot['input']), 422, 'Dòng lương chưa có dữ liệu tính, hãy tính lương trước.');
        $base = PayrollInput::fromArray($snapshot['input'] + ['params' => []]);
        $params = collect($period->parameter_versions ?? [])->map(fn ($r) => $r['value'])->all();
        $components = $this->catalog->forBranch((int) $period->branch_id, false);
        $state = $this->stateOf($line);

        $result = $this->run($this->applyState($base, $params, $state['overrides'], $state['manual'], $components), $line);
        $snapshot['used_params'] = $result->used_params;
        $line->snapshot = $snapshot;
        $this->storeResult($line, $result, $actor);
        if ($refreshAuto && $state['overrides']->isNotEmpty()) {
            $auto = $this->run($this->applyState($base, $params, collect(), $state['manual'], $components), $line);
            $this->refreshOverrideAutoValues($line, $auto, $base);
        }

        $versions = $period->parameter_versions ?? [];
        foreach ($result->used_params as $key) {
            if (isset($versions[$key])) {
                $versions[$key]['used'] = true;
            }
        }
        $period->parameter_versions = $versions;
        $period->uses_unverified_parameters = collect($versions)->contains(fn ($v) => ! empty($v['used']) && empty($v['verified']));
        $period->save();
        $this->refreshTotals($period);
    }

    private function baseInputOf(PayrollLine $line): PayrollInput
    {
        abort_unless(isset($line->snapshot['input']), 422, 'Dòng lương chưa có dữ liệu tính, hãy tính lương trước.');

        return PayrollInput::fromArray($line->snapshot['input'] + ['params' => []]);
    }

    private function effectiveField(PayrollLine $line, string $field): ?string
    {
        return match ($field) {
            'kpi_pct' => '100.00',
            default => (string) $line->getAttribute($field),
        };
    }

    private function normalizeOverride(string $field, string|int|float $value): string
    {
        $text = trim((string) $value);
        if (! preg_match('/^\d+(\.\d{1,2})?$/', $text)) {
            throw ValidationException::withMessages(['value' => 'Giá trị phải là số không âm, tối đa 2 chữ số thập phân.']);
        }
        $number = (float) $text;
        $fail = fn (string $m) => throw ValidationException::withMessages(['value' => $m]);
        if (in_array($field, self::DAY_FIELDS, true)) {
            $number > 31 && $fail('Số ngày công không được vượt 31.');

            return number_format($number, 2, '.', '');
        }
        if (in_array($field, self::HOUR_FIELDS, true)) {
            $number > 744 && $fail('Số giờ không được vượt 744.');

            return number_format($number, 2, '.', '');
        }
        if ($field === 'kpi_pct') {
            $number > 1000 && $fail('Tỷ lệ KPI không được vượt 1000%.');

            return number_format($number, 2, '.', '');
        }
        if (str_contains($text, '.')) {
            $fail('Giá trị phải là số nguyên.');
        }
        if ($field === 'dependents_count') {
            $number > 255 && $fail('Số người phụ thuộc không được vượt 255.');

            return (string) (int) $number;
        }
        $number > Money::MAX && $fail('Số tiền vượt giới hạn cho phép.');

        return (string) (int) $number;
    }

    // ---------------------------------------------------------------- nội bộ: chung

    private function lockOpen(PayrollPeriod $period): PayrollPeriod
    {
        $locked = PayrollPeriod::query()->lockForUpdate()->findOrFail($period->id);
        if (! $locked->isOpen()) {
            if ($locked->isFrozen()) {
                abort(422, 'Bảng lương đã chốt nên chỉ đọc. Hãy mở lại bảng lương trước khi thay đổi.');
            }
            throw ValidationException::withMessages(['status' => 'Kỳ lương không còn ở trạng thái mở.']);
        }

        return $locked;
    }

    private function event(PayrollPeriod $period, string $action, ?string $from, ?string $to, User $actor, ?string $reason = null, ?array $totalsBefore = null): void
    {
        PayrollPeriodEvent::create(['period_id' => $period->id, 'action' => $action, 'from_status' => $from, 'to_status' => $to, 'reason' => $reason,
            'totals_before' => $totalsBefore, 'actor_id' => $actor->id, 'created_at' => now()]);
    }

    private function log(PayrollPeriod $period, User $actor, string $event, array $properties = []): void
    {
        activity()->useLog('payroll')->performedOn($period)->causedBy($actor)
            ->withProperties(['period_id' => $period->id, 'branch_id' => $period->branch_id, 'period' => $period->period_start->format('Y-m')] + $properties)->log($event);
    }

    /** Giờ chuẩn mỗi ngày lấy từ cài đặt chi nhánh (cột có mặc định riêng); thiếu hoặc không hợp lệ thì báo lỗi, không tự đặt số. */
    private function standardHours(PayrollBranchSetting $setting): string
    {
        $hours = $setting->standard_hours_per_day;
        if ($hours === null || (float) $hours <= 0) {
            throw new \DomainException('Chi nhánh chưa cài đặt số giờ làm chuẩn mỗi ngày.');
        }

        return $this->trimDecimal((string) $hours);
    }

    private function trimDecimal(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}
