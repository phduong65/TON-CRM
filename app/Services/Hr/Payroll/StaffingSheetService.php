<?php

namespace App\Services\Hr\Payroll;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\PayrollBranchSetting;
use App\Models\PayrollStaffingLine;
use App\Models\PayrollStaffingSheet;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use OverflowException;

/**
 * Cơ cấu nhân sự tháng (bảng lương dự kiến): dựng từ hợp đồng, sao chép tháng trước, duyệt, mở lại.
 * Mọi tham số pháp lý lấy qua PayrollParameterResolver tại ngày đầu kỳ; thiếu tham số thì ghi cảnh báo
 * missing_parameter:<khoá> trên từng dòng, KHÔNG dùng mặc định lặng lẽ và KHÔNG ném lỗi chặn trang.
 * Tiền là số nguyên đồng (Money).
 */
class StaffingSheetService
{
    /** Khoá tham số mà việc dựng cơ cấu có thể cần. */
    public const PARAM_KEYS = [
        'insurance.exempt_contract_types', 'pit.flat_contract_types', 'region.minimum_wage', 'insurance.employer_rates',
        'insurance.union_fund_rate', 'insurance.reference_salary', 'insurance.cap_multiplier', 'insurance.bhtn_cap_multiplier',
    ];

    public const OTHER_CODE = 'other_taxable';

    public const OTHER_NAME = 'Khoản khác (chịu thuế)';

    /** Trạng thái kỳ lương (6c) coi là đã chốt: không cho mở lại cơ cấu. */
    public const LOCKED_PERIOD_STATUSES = ['locked', 'approved', 'paid', 'closed'];

    public function __construct(private readonly PayrollParameterResolver $resolver, private readonly PayrollComponentCatalog $catalog) {}

    // ---------------------------------------------------------------- tạo / đồng bộ

    public function dueDate(int $branchId, CarbonInterface $start): ?string
    {
        $day = PayrollBranchSetting::query()->where('branch_id', $branchId)->value('staffing_due_day');
        if (! $day) {
            return null;
        }
        $month = CarbonImmutable::parse($start)->startOfMonth();

        return $month->day(min((int) $day, $month->daysInMonth))->toDateString();
    }

    public function create(Branch $branch, CarbonInterface $period, string $source, User $actor): PayrollStaffingSheet
    {
        $start = CarbonImmutable::parse($period)->startOfMonth();

        try {
            return DB::transaction(function () use ($branch, $start, $source, $actor) {
                $sheet = PayrollStaffingSheet::create([
                    'branch_id' => $branch->id, 'period_start' => $start->toDateString(), 'status' => 'draft',
                    'due_on' => $this->dueDate((int) $branch->id, $start), 'source' => $source, 'created_by' => $actor->id,
                ]);
                $stats = $this->fill($sheet, $source, false);
                $this->log($sheet, $actor, 'created_payroll_staffing_sheet', ['source' => $source, 'lines' => $stats['added']]);

                return $sheet;
            });
        } catch (UniqueConstraintViolationException) {
            // Hai người tạo cùng lúc: bản ghi của người đến sau đụng unique(branch_id, period_start).
            throw ValidationException::withMessages(['period_start' => 'Chi nhánh này đã có cơ cấu nhân sự của tháng '.$start->format('m/Y').'.']);
        }
    }

    /**
     * Đồng bộ lại từ hợp đồng khi còn là bản nháp. keepManual=true giữ nguyên dòng HR đã sửa/thêm tay.
     *
     * @return array{added: int, updated: int, removed: int}
     */
    public function sync(PayrollStaffingSheet $sheet, User $actor, bool $keepManual = true): array
    {
        return DB::transaction(function () use ($sheet, $actor, $keepManual) {
            $locked = $this->lockDraft($sheet);
            $stats = $this->fill($locked, 'contracts', $keepManual);
            $this->log($locked, $actor, 'synced_payroll_staffing_sheet', ['keep_manual' => $keepManual] + $stats);

            return $stats;
        });
    }

    public function addEmployee(PayrollStaffingSheet $sheet, Employee $employee, User $actor): PayrollStaffingLine
    {
        return DB::transaction(function () use ($sheet, $employee, $actor) {
            $locked = $this->lockDraft($sheet);
            if ((int) $employee->branch_id !== (int) $locked->branch_id) {
                throw ValidationException::withMessages(['employee_id' => 'Nhân viên không thuộc chi nhánh của cơ cấu này.']);
            }
            if ($locked->lines()->where('employee_id', $employee->id)->exists()) {
                throw ValidationException::withMessages(['employee_id' => 'Nhân viên đã có trong cơ cấu.']);
            }
            $ctx = $this->context($locked);
            $employee->load(['team:id,name', 'position:id,name', 'hrProfile:id,employee_id,dependents_count', 'contracts' => $this->contractScope($ctx)]);
            $line = $this->createLine($locked, $employee, $ctx, true);
            $this->log($locked, $actor, 'added_payroll_staffing_line', ['line_id' => $line->id, 'employee_id' => $employee->id]);

            return $line;
        });
    }

    /** @param array<string, mixed> $data đã validate: số tiền là số nguyên đồng */
    public function updateLine(PayrollStaffingLine $line, array $data, User $actor): PayrollStaffingLine
    {
        return DB::transaction(function () use ($line, $data, $actor) {
            $sheet = $this->lockDraft($line->sheet);
            $record = PayrollStaffingLine::query()->where('sheet_id', $sheet->id)->lockForUpdate()->findOrFail($line->id);
            $input = array_key_exists('allowances', $data) ? $data['allowances'] : null;
            unset($data['allowances']);
            $before = $record->only(array_keys($data));
            $oldAllowances = $record->allowances;

            $record->fill($data);
            $record->allowances = $this->mergeAllowances($record, $input, (int) $sheet->branch_id);
            if ($record->pay_basis === 'monthly') {
                $record->hourly_rate = null;
            }
            $record->insurance_exempt_reason = $record->is_insured ? null : ($record->insurance_exempt_reason ?: 'manual');
            $this->applyEstimates($record, $this->context($sheet));
            $record->is_manual_edited = true;
            $record->save();

            $changed = [];
            foreach ($before as $field => $old) {
                if ((string) $old !== (string) $record->getAttribute($field)) {
                    $changed[$field] = ['old' => $old, 'new' => $record->getAttribute($field)];
                }
            }
            $this->log($sheet, $actor, 'updated_payroll_staffing_line', ['line_id' => $record->id, 'employee_id' => $record->employee_id,
                'changed' => $changed, 'allowances_changed' => $oldAllowances !== $record->allowances]);

            return $record;
        });
    }

    public function removeLine(PayrollStaffingLine $line, User $actor): void
    {
        DB::transaction(function () use ($line, $actor) {
            $sheet = $this->lockDraft($line->sheet);
            $record = PayrollStaffingLine::query()->where('sheet_id', $sheet->id)->lockForUpdate()->findOrFail($line->id);
            $record->delete();
            $this->log($sheet, $actor, 'removed_payroll_staffing_line', ['line_id' => $record->id, 'employee_id' => $record->employee_id]);
        });
    }

    public function destroy(PayrollStaffingSheet $sheet, User $actor): void
    {
        DB::transaction(function () use ($sheet, $actor) {
            $locked = $this->lockDraft($sheet);
            if (Schema::hasTable('payroll_periods') && Schema::hasColumn('payroll_periods', 'staffing_sheet_id')
                && DB::table('payroll_periods')->where('staffing_sheet_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['sheet' => 'Cơ cấu đã được dùng cho kỳ lương, không thể xoá.']);
            }
            $this->log($locked, $actor, 'deleted_payroll_staffing_sheet', ['lines' => $locked->lines()->count()]);
            $locked->delete();
        });
    }

    // ---------------------------------------------------------------- duyệt / mở lại

    /** @return bool false nếu đã duyệt từ trước (không đổi gì). */
    public function approve(PayrollStaffingSheet $sheet, User $actor): bool
    {
        return DB::transaction(function () use ($sheet, $actor) {
            $locked = PayrollStaffingSheet::query()->lockForUpdate()->findOrFail($sheet->id);
            if ($locked->isApproved()) {
                return false;
            }
            $lines = $locked->lines()->with('employee:id,code,name')->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['sheet' => 'Cơ cấu chưa có nhân viên nào để duyệt.']);
            }
            $blocked = $lines->filter(fn (PayrollStaffingLine $l) => $l->blockingWarnings() !== []);
            if ($blocked->isNotEmpty()) {
                $names = $blocked->map(fn ($l) => ($l->employee?->code ?? '#'.$l->employee_id))->take(8)->implode(', ');
                throw ValidationException::withMessages(['sheet' => "Còn {$blocked->count()} dòng chưa đủ điều kiện duyệt (thiếu hợp đồng, lương cơ bản bằng 0 hoặc thiếu lương giờ): {$names}."]);
            }
            $locked->update(['status' => 'approved', 'approved_by' => $actor->id, 'approved_at' => now()]);
            $this->log($locked, $actor, 'approved_payroll_staffing_sheet', ['lines' => $lines->count()]);

            return true;
        });
    }

    public function reopen(PayrollStaffingSheet $sheet, User $actor, string $reason): void
    {
        DB::transaction(function () use ($sheet, $actor, $reason) {
            $locked = PayrollStaffingSheet::query()->lockForUpdate()->findOrFail($sheet->id);
            if (! $locked->isApproved()) {
                throw ValidationException::withMessages(['reason' => 'Cơ cấu đang là bản nháp, không cần mở lại.']);
            }
            if ($this->hasLockedPayrollPeriod($locked)) {
                throw ValidationException::withMessages(['reason' => 'Kỳ lương của tháng này đã được chốt, không thể mở lại cơ cấu.']);
            }
            $locked->update(['status' => 'draft', 'approved_by' => null, 'approved_at' => null,
                'reopened_count' => $locked->reopened_count + 1, 'last_reopen_reason' => mb_substr($reason, 0, 500)]);
            $this->log($locked, $actor, 'reopened_payroll_staffing_sheet', ['reason' => mb_substr($reason, 0, 500)]);
        });
    }

    /** Kỳ lương (6c) cùng chi nhánh/tháng đã chốt? Bảng payroll_periods chưa có thì bỏ qua. */
    public function hasLockedPayrollPeriod(PayrollStaffingSheet $sheet): bool
    {
        if (! Schema::hasTable('payroll_periods') || ! Schema::hasColumns('payroll_periods', ['branch_id', 'period_start', 'status'])) {
            return false;
        }

        return DB::table('payroll_periods')->where('branch_id', $sheet->branch_id)
            ->where('period_start', $sheet->period_start->toDateString())
            ->whereIn('status', self::LOCKED_PERIOD_STATUSES)->exists();
    }

    // ---------------------------------------------------------------- tham số, cảnh báo

    /** Khoá tham số cần cho việc dựng cơ cấu nhưng chưa có hiệu lực tại ngày đầu kỳ. */
    public function missingParameters(PayrollStaffingSheet $sheet): array
    {
        $found = $this->resolver->resolveAvailable(self::PARAM_KEYS, (int) $sheet->branch_id, $sheet->period_start->toDateString());

        return array_values(array_diff(self::PARAM_KEYS, array_keys($found)));
    }

    /** Lương tối thiểu tháng của vùng chi nhánh (đồng), hoặc null nếu thiếu vùng/tham số. */
    public function minimumWage(int $branchId, string $on): ?int
    {
        $region = PayrollBranchSetting::query()->where('branch_id', $branchId)->value('wage_region');
        $found = $this->resolver->resolveAvailable(['region.minimum_wage'], $branchId, $on);

        return $this->regionWage($found['region.minimum_wage'] ?? null, $region);
    }

    /** Lương tối thiểu tháng (đồng) của một vùng trong giá trị tham số region.minimum_wage, hoặc null. */
    public function regionWage(?ResolvedParameter $param, ?string $region): ?int
    {
        $value = $param && $region && is_array($param->value) ? ($param->value[$region] ?? null) : null;

        return is_numeric($value) ? Money::fromDecimal((string) $value) : null;
    }

    // ---------------------------------------------------------------- dựng dòng

    /** @return array{added: int, updated: int, removed: int} */
    private function fill(PayrollStaffingSheet $sheet, string $source, bool $keepManual): array
    {
        $stats = ['added' => 0, 'updated' => 0, 'removed' => 0];
        if ($source === 'manual') {
            return $stats;
        }
        $ctx = $this->context($sheet);
        $employees = $this->eligibleEmployees($sheet, $ctx);
        $existing = $sheet->lines()->get()->keyBy('employee_id');
        $previous = $source === 'previous' ? $this->previousLines($sheet) : collect();

        foreach ($employees as $employee) {
            $line = $existing->get($employee->id);
            if ($line) {
                if ($keepManual && $line->is_manual_edited) {
                    $this->applyEstimates($line, $ctx);
                    $line->save();
                } else {
                    $this->rebuild($line, $employee, $ctx);
                    $stats['updated']++;
                }
            } else {
                $this->createLine($sheet, $employee, $ctx, false, $previous->get($employee->id));
                $stats['added']++;
            }
        }
        $eligibleIds = $employees->pluck('id')->flip();
        foreach ($existing as $employeeId => $line) {
            if (! $eligibleIds->has($employeeId) && ! ($keepManual && $line->is_manual_edited)) {
                $line->delete();
                $stats['removed']++;
            }
        }

        return $stats;
    }

    /** Dòng cơ cấu đã duyệt của tháng liền trước, khoá theo employee_id. */
    private function previousLines(PayrollStaffingSheet $sheet): Collection
    {
        $prev = PayrollStaffingSheet::query()->where('branch_id', $sheet->branch_id)->where('status', 'approved')
            ->where('period_start', $sheet->period_start->subMonthNoOverflow()->startOfMonth()->toDateString())->first();

        return $prev ? $prev->lines()->get()->keyBy('employee_id') : collect();
    }

    private function createLine(PayrollStaffingSheet $sheet, Employee $employee, array $ctx, bool $manual, ?PayrollStaffingLine $previous = null): PayrollStaffingLine
    {
        $line = new PayrollStaffingLine(['sheet_id' => $sheet->id, 'employee_id' => $employee->id]);
        if ($previous) {
            $this->copyFrom($line, $previous, $employee);
        } else {
            $this->applyContract($line, $employee, $ctx);
        }
        $line->is_manual_edited = $manual;
        $this->applyEstimates($line, $ctx);
        $line->save();

        return $line;
    }

    private function rebuild(PayrollStaffingLine $line, Employee $employee, array $ctx): void
    {
        $this->applyContract($line, $employee, $ctx);
        $line->is_manual_edited = false;
        $this->applyEstimates($line, $ctx);
        $line->save();
    }

    private function copyFrom(PayrollStaffingLine $line, PayrollStaffingLine $previous, Employee $employee): void
    {
        $line->fill($previous->only(['contract_id', 'contract_type', 'pay_basis', 'base_salary', 'performance_salary', 'hourly_rate', 'insured_salary',
            'is_insured', 'insurance_exempt_reason', 'pit_method', 'has_commitment_08', 'dependents_count', 'allowances']));
        $line->team_name = $employee->team?->name;
        $line->position_title = $previous->position_title ?? $employee->position?->name;
        $line->employment_type = $employee->employment_type;
        // Cảnh báo cấu trúc của tháng trước (đổi hợp đồng giữa tháng...) không còn đúng với tháng này.
        $line->warnings = [];
    }

    private function applyContract(PayrollStaffingLine $line, Employee $employee, array $ctx): void
    {
        $candidates = $employee->contracts;
        $contract = $this->pickContract($candidates, $ctx);
        $structural = [];
        $line->fill([
            'contract_id' => $contract?->id,
            'team_name' => $employee->team?->name,
            'position_title' => $contract?->position_title ?: $employee->position?->name,
            'contract_type' => $contract?->type,
            'employment_type' => $employee->employment_type,
            'pay_basis' => 'monthly',
            'base_salary' => $contract ? Money::fromDecimal((string) $contract->base_salary) : 0,
            'performance_salary' => $contract ? Money::fromDecimal((string) $contract->performance_salary) : 0,
            'hourly_rate' => null,
            'insured_salary' => $contract ? Money::fromDecimal($contract->insuranceSalary()) : 0,
            'has_commitment_08' => false,
            'dependents_count' => min(255, max(0, (int) ($employee->hrProfile?->dependents_count ?? 0))),
        ]);

        if (! $contract) {
            $structural[] = 'missing_contract';
        }
        if ($candidates->count() > 1) {
            $structural[] = 'contract_changed_mid_month';
        }

        $line->is_insured = true;
        $line->insurance_exempt_reason = null;
        $line->pit_method = 'progressive';
        $missingTypeParams = [];
        if ($contract) {
            if ($ctx['exemptTypes'] === null) {
                $missingTypeParams[] = 'insurance.exempt_contract_types';
            } elseif (in_array($contract->type, $ctx['exemptTypes'], true)) {
                $line->is_insured = false;
                $line->insurance_exempt_reason = 'contract_type_exempt';
            }
            if ($ctx['flatTypes'] === null) {
                $missingTypeParams[] = 'pit.flat_contract_types';
            } elseif (in_array($contract->type, $ctx['flatTypes'], true)) {
                $line->pit_method = 'flat';
            }
        }

        [$allowances, $unmapped] = $this->allowancesFromContract($contract, $ctx);
        $line->allowances = $allowances;
        foreach ($unmapped as $name) {
            $structural[] = 'unmapped_allowance:'.$name;
        }
        // Cảnh báo thiếu tham số loại hợp đồng là cảnh báo cấu trúc (chỉ sinh lúc dựng từ hợp đồng).
        $line->warnings = array_merge($structural, array_map(fn ($k) => 'missing_parameter:'.$k, $missingTypeParams));
    }

    /** @return array{0: array<int, array<string, mixed>>, 1: array<int, string>} */
    private function allowancesFromContract(?EmployeeContract $contract, array $ctx): array
    {
        $entries = [];
        $unmapped = [];
        foreach ($contract?->allowances ?? [] as $row) {
            $amount = is_numeric($row['amount'] ?? null) ? Money::fromDecimal((string) $row['amount']) : 0;
            $name = trim((string) ($row['name'] ?? ''));
            if ($amount <= 0 || $name === '') {
                continue;
            }
            $component = $this->catalog->matchIn($ctx['components'], $name);
            $isUnmapped = $component === null;
            if ($isUnmapped) {
                $component = $ctx['components']->get(self::OTHER_CODE);
                $unmapped[] = $name;
            }
            $calc = ($row['unit'] ?? 'monthly') === 'workday' ? 'per_workday' : (! empty($row['prorated']) ? 'prorated' : 'fixed_monthly');
            $entry = [
                'component_id' => $component?->id, 'code' => $component?->code ?? self::OTHER_CODE,
                'name' => $isUnmapped ? ($component?->name ?? self::OTHER_NAME) : $component->name,
                'calc_type' => $calc, 'day_basis' => $component?->day_basis ?? 'worked', 'amount' => $amount,
                'rate' => $component?->rate !== null ? (string) $component->rate : null,
                'is_taxable' => $component ? (bool) $component->is_taxable : true,
                'tax_exempt_cap' => $component?->tax_exempt_cap !== null ? Money::fromDecimal((string) $component->tax_exempt_cap) : null,
                'counts_for_insurance' => $isUnmapped ? ! empty($row['insured']) : (bool) $component->counts_for_insurance,
            ];
            $key = $entry['code'].'|'.$calc;
            if (isset($entries[$key])) {
                $entries[$key]['amount'] += $amount;
            } else {
                $entries[$key] = $entry;
            }
        }

        return [array_values($entries), array_values(array_unique($unmapped))];
    }

    /** Hợp đồng còn hiệu lực cuối tháng; không có thì hợp đồng hiệu lực gần nhất trong tháng. */
    private function pickContract(Collection $candidates, array $ctx): ?EmployeeContract
    {
        $end = $ctx['end']->toDateString();
        $effectiveEnd = function (EmployeeContract $c) use ($end): string {
            $dates = array_filter([$end, $c->ends_on?->toDateString(), $c->terminated_on?->toDateString()]);

            return min($dates);
        };

        return $candidates->sortByDesc(fn (EmployeeContract $c) => $effectiveEnd($c).'|'.$c->starts_on->toDateString().'|'.str_pad((string) $c->id, 12, '0', STR_PAD_LEFT))->first();
    }

    // ---------------------------------------------------------------- ước tính

    /** Gán estimated_gross, estimated_employer_cost và tính lại cảnh báo (giữ cảnh báo cấu trúc). */
    private function applyEstimates(PayrollStaffingLine $line, array $ctx): void
    {
        $keep = array_values(array_filter($line->warnings ?? [], function ($w) {
            $code = PayrollStaffingLine::warningCode($w);

            return in_array($code, PayrollStaffingLine::STRUCTURAL_WARNINGS, true)
                || ($code === 'missing_parameter' && in_array(substr($w, strlen('missing_parameter:')), ['insurance.exempt_contract_types', 'pit.flat_contract_types'], true));
        }));
        $warnings = [];
        $gross = 0;
        $cost = 0; // null = chưa đủ dữ liệu để ước tính chi phí

        try {
            $allowances = $line->allowances ?? [];
            $hourly = $line->pay_basis === 'hourly';
            $needsDays = $hourly || collect($allowances)->contains('calc_type', 'per_workday');
            if ($hourly && ($ctx['hoursMissing'] ?? false)) {
                $warnings[] = 'standard_hours_missing';
            }
            if ($needsDays && $ctx['daysAssumed']) {
                $warnings[] = 'standard_days_assumed';
            }

            if ($hourly) {
                if ((float) $line->hourly_rate <= 0) {
                    $warnings[] = 'hourly_rate_missing';
                }
                $base = Money::prorate(Money::prorate(Money::fromDecimal((string) ($line->hourly_rate ?? 0)), $ctx['days'], '1'), $ctx['hours'], '1');
            } else {
                if ((float) $line->base_salary <= 0) {
                    $warnings[] = 'base_salary_zero';
                }
                $base = Money::fromDecimal((string) $line->base_salary);
            }
            $insured = Money::fromDecimal((string) $line->insured_salary);
            $gross = $base + Money::fromDecimal((string) $line->performance_salary);
            foreach ($allowances as $a) {
                $amount = (int) ($a['amount'] ?? 0);
                $gross += match ($a['calc_type'] ?? 'fixed_monthly') {
                    'per_workday' => Money::prorate($amount, $ctx['days'], '1'),
                    'pct_insured_salary' => isset($a['rate']) && $a['rate'] !== null ? Money::mulRate($insured, (string) $a['rate']) : 0,
                    default => $amount,
                };
            }
            $cost = $gross;
            if ($line->is_insured) {
                $employer = $this->employerInsurance($insured, $ctx, $warnings);
                if ($employer === null) {
                    $cost = null;
                } else {
                    $cost = $gross + $employer;
                }
                if ($ctx['minWage'] !== null && $insured < $ctx['minWage']) {
                    $warnings[] = 'insured_below_minimum';
                }
            }
        } catch (OverflowException|\InvalidArgumentException) {
            $warnings[] = 'amount_out_of_range';
            $gross = 0;
            $cost = null;
        }

        $line->estimated_gross = $gross;
        $line->estimated_employer_cost = $cost;
        $line->warnings = array_values(array_unique(array_merge($keep, $warnings)));
    }

    /** Phần bảo hiểm và công đoàn doanh nghiệp đóng (đồng); null nếu thiếu tham số (kèm cảnh báo). */
    private function employerInsurance(int $insured, array $ctx, array &$warnings): ?int
    {
        $required = ['insurance.employer_rates', 'insurance.union_fund_rate', 'insurance.reference_salary', 'insurance.cap_multiplier', 'insurance.bhtn_cap_multiplier'];
        $blocked = false;
        if ($ctx['region'] === null) {
            $warnings[] = 'wage_region_missing';
            $blocked = true;
        }
        foreach (array_merge($required, ['region.minimum_wage']) as $key) {
            if (in_array($key, $ctx['missing'], true)) {
                $warnings[] = 'missing_parameter:'.$key;
                $blocked = true;
            }
        }
        if (! $blocked && $ctx['minWage'] === null) {
            $warnings[] = 'region_wage_missing:'.$ctx['region'];
            $blocked = true;
        }
        if ($blocked) {
            return null;
        }
        $p = $ctx['params'];

        $baseSocial = min($insured, Money::fromDecimal((string) $p['insurance.reference_salary']->value) * (int) $p['insurance.cap_multiplier']->value);
        $baseUnemployment = min($insured, $ctx['minWage'] * (int) $p['insurance.bhtn_cap_multiplier']->value);
        $total = 0;
        foreach ((array) $p['insurance.employer_rates']->value as $kind => $pct) {
            $total += Money::mulRate($kind === 'unemployment' ? $baseUnemployment : $baseSocial, (string) $pct);
        }

        return $total + Money::mulRate($baseSocial, (string) $p['insurance.union_fund_rate']->value);
    }

    // ---------------------------------------------------------------- bối cảnh, truy vấn

    /** @return array<string, mixed> */
    public function context(PayrollStaffingSheet $sheet): array
    {
        $branchId = (int) $sheet->branch_id;
        $start = CarbonImmutable::parse($sheet->period_start)->startOfMonth();
        $params = $this->resolver->resolveAvailable(self::PARAM_KEYS, $branchId, $start->toDateString());
        $setting = PayrollBranchSetting::forBranch($branchId);

        $daysAssumed = ! ($setting->standard_days_mode === 'fixed' && $setting->standard_days_fixed !== null);
        $days = $daysAssumed ? (string) $this->weekdays($start) : $this->trimDecimal((string) $setting->standard_days_fixed);
        $list = fn (string $key) => isset($params[$key]) && is_array($params[$key]->value) ? array_values($params[$key]->value) : null;

        return [
            'branchId' => $branchId, 'start' => $start, 'end' => $start->endOfMonth()->startOfDay(), 'params' => $params,
            'missing' => array_values(array_diff(self::PARAM_KEYS, array_keys($params))),
            'region' => $setting->wage_region ?: null,
            'minWage' => $this->regionWage($params['region.minimum_wage'] ?? null, $setting->wage_region ?: null),
            'exemptTypes' => $list('insurance.exempt_contract_types'), 'flatTypes' => $list('pit.flat_contract_types'),
            'days' => $days === '' ? '0' : $days, 'daysAssumed' => $daysAssumed,
            // Giờ chuẩn lấy từ cài đặt chi nhánh; thiếu/không hợp lệ thì KHÔNG tự đặt số: ước tính theo giờ = 0 kèm cảnh báo standard_hours_missing (không chặn trang).
            'hours' => (float) $setting->standard_hours_per_day > 0 ? $this->trimDecimal((string) $setting->standard_hours_per_day) : '0',
            'hoursMissing' => ! ((float) $setting->standard_hours_per_day > 0),
            'components' => $this->catalog->forBranch($branchId, false),
        ];
    }

    private function trimDecimal(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    /** Số ngày thứ Hai đến thứ Sáu trong tháng: giả định tạm khi chi nhánh chưa cố định số ngày công chuẩn (luôn kèm cảnh báo). */
    private function weekdays(CarbonImmutable $start): int
    {
        $count = 0;
        for ($d = $start; $d->month === $start->month; $d = $d->addDay()) {
            $count += $d->isWeekday() ? 1 : 0;
        }

        return $count;
    }

    private function contractScope(array $ctx): \Closure
    {
        $start = $ctx['start']->toDateString();
        $end = $ctx['end']->toDateString();

        return fn ($q) => $this->overlap($q, $start, $end)->orderBy('starts_on');
    }

    private function overlap($query, string $start, string $end)
    {
        return $query->whereDate('starts_on', '<=', $end)
            ->where(fn ($w) => $w->whereNull('ends_on')->orWhereDate('ends_on', '>=', $start))
            ->where(fn ($w) => $w->whereNull('terminated_on')->orWhereDate('terminated_on', '>=', $start));
    }

    /** Nhân viên thuộc cơ cấu: vào làm trước cuối tháng; đang làm hoặc nghỉ từ đầu tháng; bản xoá mềm chỉ khi có hợp đồng/công trong tháng. */
    private function eligibleEmployees(PayrollStaffingSheet $sheet, array $ctx): Collection
    {
        $start = $ctx['start']->toDateString();
        $end = $ctx['end']->toDateString();

        return Employee::withTrashed()->where('branch_id', $sheet->branch_id)
            ->where(fn (Builder $q) => $q->whereNull('joined_at')->orWhereDate('joined_at', '<=', $end))
            ->where(function (Builder $q) use ($start, $end) {
                $q->where(fn ($w) => $w->where('is_active', true)->whereNull('deleted_at'))
                    ->orWhereDate('resigned_on', '>=', $start)
                    ->orWhere(fn ($w) => $w->whereNotNull('deleted_at')->whereNull('resigned_on')->where(fn ($x) => $x
                        ->whereHas('contracts', fn ($c) => $this->overlap($c, $start, $end))
                        ->orWhereHas('attendanceLogs', fn ($a) => $a->whereBetween('work_date', [$start, $end]))));
            })
            ->with(['team:id,name', 'position:id,name', 'hrProfile:id,employee_id,dependents_count', 'contracts' => $this->contractScope($ctx)])
            ->orderBy('code')->get();
    }

    /**
     * @param array<int, array<string, mixed>>|null $input theo mã khoản: code => tổng số tiền (đồng).
     *   Form hiển thị TỔNG theo mã. Mã nào có tổng không đổi thì giữ nguyên các mục hiện có; mã nào đổi thì gộp
     *   mọi mục cùng mã thành đúng một mục (lấy thuộc tính của mục đầu), nên lưu lặp lại không cộng dồn.
     */
    private function mergeAllowances(PayrollStaffingLine $line, ?array $input, int $branchId): array
    {
        $current = array_values($line->allowances ?? []);
        if ($input === null) {
            return $current;
        }
        $components = $this->catalog->forBranch($branchId);
        foreach ($input as $code => $amount) {
            $code = (string) $code;
            $amount = max(0, (int) $amount);
            $same = array_values(array_filter($current, fn ($a) => ($a['code'] ?? null) === $code));
            if ($same !== []) {
                if ($amount === (int) array_sum(array_map(fn ($a) => (int) ($a['amount'] ?? 0), $same))) {
                    continue;
                }
                $first = $same[0];
                $current = array_values(array_filter($current, fn ($a) => ($a['code'] ?? null) !== $code));
                if ($amount > 0) {
                    $current[] = ['amount' => $amount] + $first;
                }
                continue;
            }
            $component = $components->get($code);
            if ($amount > 0 && $component) {
                $current[] = [
                    'component_id' => $component->id, 'code' => $component->code, 'name' => $component->name,
                    'calc_type' => $component->calc_type, 'day_basis' => $component->day_basis, 'amount' => $amount,
                    'rate' => $component->rate !== null ? (string) $component->rate : null, 'is_taxable' => (bool) $component->is_taxable,
                    'tax_exempt_cap' => $component->tax_exempt_cap !== null ? Money::fromDecimal((string) $component->tax_exempt_cap) : null,
                    'counts_for_insurance' => (bool) $component->counts_for_insurance,
                ];
            }
        }

        return array_values($current);
    }

    private function lockDraft(PayrollStaffingSheet $sheet): PayrollStaffingSheet
    {
        $locked = PayrollStaffingSheet::query()->lockForUpdate()->findOrFail($sheet->id);
        abort_unless($locked->isDraft(), 422, 'Cơ cấu đã duyệt nên chỉ đọc. Hãy mở lại cơ cấu trước khi chỉnh sửa.');

        return $locked;
    }

    private function log(PayrollStaffingSheet $sheet, User $actor, string $event, array $properties = []): void
    {
        activity()->useLog('payroll')->performedOn($sheet)->causedBy($actor)
            ->withProperties(['sheet_id' => $sheet->id, 'branch_id' => $sheet->branch_id, 'period' => $sheet->period_start->format('Y-m')] + $properties)->log($event);
    }
}
