<?php

namespace App\Services\Hr;

use App\Models\Employee;
use App\Models\EmployeeDocumentType;
use App\Models\EmployeeDocumentWaiver;
use App\Models\EmployeeFile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Ma trận giấy tờ hồ sơ. Trạng thái ô: ok | expired | missing | not_applicable | waived.
 * Trạng thái được tính từ expires_on, không lưu cột status.
 */
class DocumentComplianceService
{
    public const OK = 'ok';

    public const EXPIRED = 'expired';

    public const MISSING = 'missing';

    public const NOT_APPLICABLE = 'not_applicable';

    public const WAIVED = 'waived';

    /** Danh mục đang bật (1 query). */
    public function types(): Collection
    {
        return EmployeeDocumentType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @return array<int, array{cells: array<int,string>, applicable: int, ok: int, percent: int, missing_names: array<int,string>}>
     */
    public function matrix(Collection $employees, ?Collection $types = null): array
    {
        $types ??= $this->types();
        $ids = $employees->pluck('id')->all();
        if (! $ids || $types->isEmpty()) {
            return $employees->mapWithKeys(fn (Employee $e) => [$e->id => $this->emptyRow()])->all();
        }

        // Tập (employee_id|type_id) => có ít nhất 1 file còn hạn / chỉ có file hết hạn
        $valid = [];
        $any = [];
        $today = today();
        EmployeeFile::query()->whereIn('employee_id', $ids)->whereNotNull('document_type_id')
            ->get(['employee_id', 'document_type_id', 'expires_on'])
            ->each(function (EmployeeFile $f) use (&$valid, &$any, $today) {
                $key = $f->employee_id.'|'.$f->document_type_id;
                $any[$key] = true;
                if ($f->expires_on === null || $f->expires_on->gte($today)) {
                    $valid[$key] = true;
                }
            });

        $waived = [];
        EmployeeDocumentWaiver::query()->whereIn('employee_id', $ids)->get(['employee_id', 'document_type_id'])
            ->each(function (EmployeeDocumentWaiver $w) use (&$waived) {
                $waived[$w->employee_id.'|'.$w->document_type_id] = true;
            });

        $result = [];
        foreach ($employees as $employee) {
            $row = $this->emptyRow();
            foreach ($types as $type) {
                $key = $employee->id.'|'.$type->id;
                if (! $type->appliesTo($employee)) {
                    $status = self::NOT_APPLICABLE;
                } elseif (isset($waived[$key])) {
                    $status = self::WAIVED;
                } elseif (isset($valid[$key])) {
                    $status = self::OK;
                } elseif (isset($any[$key])) {
                    $status = self::EXPIRED;
                } else {
                    $status = self::MISSING;
                }
                $row['cells'][$type->id] = $status;
                if ($type->is_required && $status !== self::NOT_APPLICABLE && $status !== self::WAIVED) {
                    $row['applicable']++;
                    if ($status === self::OK) {
                        $row['ok']++;
                    } else {
                        $row['missing_names'][] = $type->name;
                    }
                }
            }
            $row['percent'] = $row['applicable'] === 0 ? 100 : (int) floor($row['ok'] * 100 / $row['applicable']);
            $result[$employee->id] = $row;
        }

        return $result;
    }

    /** Đủ hồ sơ / tổng số NV trong phạm vi (dùng cho M2). */
    public function summary(Builder $scope): array
    {
        $types = $this->types();
        $complete = 0;
        $total = 0;
        (clone $scope)->setEagerLoads([])->orderBy('employees.id')->chunk(500, function ($chunk) use ($types, &$complete, &$total) {
            foreach ($this->matrix($chunk->values(), $types) as $row) {
                $total++;
                if ($row['missing_names'] === []) {
                    $complete++;
                }
            }
        });

        return ['complete' => $complete, 'total' => $total];
    }

    /**
     * Checklist của 1 nhân viên (tab "Tài liệu hồ sơ").
     *
     * @return array{rows: array<int, array{type: EmployeeDocumentType, status: string, files: Collection, waiver: ?EmployeeDocumentWaiver}>, percent: int, applicable: int, ok: int}
     */
    public function forEmployee(Employee $employee): array
    {
        $types = $this->types();
        $files = EmployeeFile::query()->where('employee_id', $employee->id)->whereNotNull('document_type_id')->orderByDesc('id')->get()->groupBy('document_type_id');
        $waivers = EmployeeDocumentWaiver::query()->where('employee_id', $employee->id)->get()->keyBy('document_type_id');
        $today = today();

        $rows = [];
        $applicable = 0;
        $ok = 0;
        foreach ($types as $type) {
            $typeFiles = $files->get($type->id, collect());
            $waiver = $waivers->get($type->id);
            if (! $type->appliesTo($employee)) {
                $status = self::NOT_APPLICABLE;
            } elseif ($waiver) {
                $status = self::WAIVED;
            } elseif ($typeFiles->contains(fn ($f) => $f->expires_on === null || $f->expires_on->gte($today))) {
                $status = self::OK;
            } elseif ($typeFiles->isNotEmpty()) {
                $status = self::EXPIRED;
            } else {
                $status = self::MISSING;
            }
            if ($type->is_required && ! in_array($status, [self::NOT_APPLICABLE, self::WAIVED], true)) {
                $applicable++;
                $ok += $status === self::OK ? 1 : 0;
            }
            $rows[] = ['type' => $type, 'status' => $status, 'files' => $typeFiles, 'waiver' => $waiver];
        }

        return ['rows' => $rows, 'percent' => $applicable === 0 ? 100 : (int) floor($ok * 100 / $applicable), 'applicable' => $applicable, 'ok' => $ok];
    }

    private function emptyRow(): array
    {
        return ['cells' => [], 'applicable' => 0, 'ok' => 0, 'percent' => 100, 'missing_names' => []];
    }
}
