<?php

namespace App\Exports;

use App\Models\InsuranceMonthlyLine;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

/**
 * Danh sách đóng BHXH của một tháng ra Excel. Ô văn bản đi qua PayrollPeriodExport::safe (chống formula injection);
 * các cột tiền (từ cột E) là ô số.
 */
class InsuranceMonthlyExport extends StringValueBinder implements FromCollection, WithCustomValueBinder, WithHeadings
{
    /** Cột đầu tiên chứa số tiền (E). */
    private const FIRST_NUMERIC_COLUMN = 5;

    /** @param Collection<int, InsuranceMonthlyLine> $lines đã nạp employee và branch */
    public function __construct(private readonly Collection $lines, private readonly array $branchNames = []) {}

    public function headings(): array
    {
        return ['STT', 'Mã nhân viên', 'Họ tên', 'Chi nhánh', 'Lương đóng bảo hiểm', 'Căn cứ BHXH, BHYT', 'Căn cứ BHTN',
            'NLĐ: Hưu trí tử tuất', 'NLĐ: Y tế', 'NLĐ: Thất nghiệp', 'DN: Ốm đau thai sản', 'DN: Hưu trí tử tuất', 'DN: TNLĐ BNN', 'DN: Y tế', 'DN: Thất nghiệp',
            'Kinh phí công đoàn', 'Tổng người lao động', 'Tổng doanh nghiệp', 'Tổng nộp BHXH', 'Đóng bảo hiểm', 'Lý do không đóng', 'Biến động'];
    }

    /** @return Collection<int, array<int, int|string>> */
    public function collection(): Collection
    {
        $safe = fn ($v) => PayrollPeriodExport::safe($v);
        $int = fn ($v) => (int) round((float) $v);

        return $this->lines->values()->map(fn (InsuranceMonthlyLine $l, int $i) => [
            $i + 1, $safe($l->employee?->code), $safe($l->employee?->name), $safe($this->branchNames[$l->branch_id] ?? ''),
            $int($l->insured_salary), $int($l->base_social), $int($l->base_unemployment),
            $int($l->emp_retirement), $int($l->emp_health), $int($l->emp_unemployment),
            $int($l->er_sickness), $int($l->er_retirement), $int($l->er_occupational), $int($l->er_health), $int($l->er_unemployment),
            $int($l->er_union_fund), $int($l->employee_total), $int($l->employer_total), $int($l->total),
            $l->is_insured ? 'Có' : 'Không', $safe($l->skipReasonLabel()), $safe(InsuranceMonthlyLine::CHANGE_TYPES[$l->change_type] ?? ''),
        ]);
    }

    public function bindValue(Cell $cell, $value)
    {
        $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($cell->getColumn());
        if (is_int($value) && $cell->getRow() > 1 && $column >= self::FIRST_NUMERIC_COLUMN && $column <= 19) {
            $cell->setValueExplicit($value, DataType::TYPE_NUMERIC);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
