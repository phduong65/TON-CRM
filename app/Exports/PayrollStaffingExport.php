<?php

namespace App\Exports;

use App\Models\EmployeeContract;
use App\Models\PayrollStaffingLine;
use App\Models\PayrollStaffingSheet;
use Illuminate\Support\Collection;

/** Xuất cơ cấu nhân sự tháng ra Excel. Ô văn bản bắt đầu bằng = + - @ được thêm dấu nháy để không bị Excel hiểu là công thức. */
class PayrollStaffingExport extends HrReceiptExport
{
    /** @param array<string, string> $allowanceColumns code => tên cột */
    public function __construct(Collection $rows, private readonly array $allowanceColumns)
    {
        parent::__construct($rows);
        // Chỉ giá trị kiểu int/float mới thành ô số; mọi chuỗi vẫn là ô văn bản (chống formula injection).
        $this->setNumericConversion(false);
    }

    public function headings(): array
    {
        return array_merge(
            ['STT', 'Mã nhân viên', 'Họ tên', 'Bộ phận', 'Chức danh', 'Loại hợp đồng', 'Hình thức trả lương', 'Lương cơ bản', 'Lương hiệu quả', 'Lương giờ',
                'Lương đóng bảo hiểm', 'Đóng bảo hiểm', 'Cách khấu trừ thuế', 'Số người phụ thuộc'],
            array_map(fn ($name) => self::safe($name), array_values($this->allowanceColumns)),
            ['Tổng thu nhập theo hợp đồng', 'Chi phí dự kiến', 'Cảnh báo', 'Ghi chú'],
        );
    }

    /** Chống formula injection: thêm dấu nháy đơn trước ký tự mở đầu nguy hiểm. */
    public static function safe(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return $text !== '' && preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }

    /** @return Collection<int, array<int, string|int>> tiền là số nguyên đồng (ô số), chuỗi đã qua safe() */
    public static function rows(PayrollStaffingSheet $sheet, Collection $lines, array $allowanceColumns): Collection
    {
        $money = fn ($v) => (int) round((float) $v);

        return $lines->values()->map(function (PayrollStaffingLine $l, int $i) use ($allowanceColumns, $money) {
            $byCode = collect($l->allowances ?? [])->groupBy('code')->map(fn ($g) => $g->sum('amount'));

            return array_merge(
                [$i + 1, self::safe($l->employee?->code), self::safe($l->employee?->name), self::safe($l->team_name), self::safe($l->position_title),
                    self::safe(EmployeeContract::TYPES[$l->contract_type] ?? $l->contract_type), PayrollStaffingLine::PAY_BASES[$l->pay_basis] ?? $l->pay_basis,
                    $money($l->base_salary), $money($l->performance_salary), $l->hourly_rate !== null ? $money($l->hourly_rate) : '',
                    $money($l->insured_salary), $l->is_insured ? 'Có' : 'Không', PayrollStaffingLine::PIT_METHODS[$l->pit_method] ?? $l->pit_method, (int) $l->dependents_count],
                collect(array_keys($allowanceColumns))->map(fn ($code) => $byCode->has($code) ? $money($byCode[$code]) : '')->all(),
                [$money($l->estimated_gross), $l->estimated_employer_cost === null ? '—' : $money($l->estimated_employer_cost),
                    self::safe(collect($l->warnings ?? [])->map(fn ($w) => PayrollStaffingLine::warningLabel($w))->implode('; ')), self::safe($l->note)],
            );
        });
    }
}
