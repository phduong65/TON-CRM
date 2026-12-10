<?php

namespace App\Exports;

use App\Models\EmployeeContract;
use App\Models\PayrollLine;
use Illuminate\Support\Collection;

/** Xuất bảng lương tháng ra Excel. Ô văn bản bắt đầu bằng = + - @ được thêm dấu nháy để không bị Excel hiểu là công thức. */
class PayrollPeriodExport extends HrReceiptExport
{
    /** @param array<string, string> $itemColumns code => tên cột khoản */
    public function __construct(Collection $rows, private readonly array $itemColumns)
    {
        parent::__construct($rows);
    }

    public function headings(): array
    {
        return array_merge(
            ['STT', 'Mã nhân viên', 'Họ tên', 'Bộ phận', 'Chức danh', 'Loại hợp đồng', 'Công chuẩn', 'Ngày hưởng lương', 'Giờ tăng ca thường', 'Giờ tăng ca nghỉ', 'Giờ tăng ca lễ',
                'Lương cơ bản', 'Lương theo công', 'Tăng ca', 'Ca đêm'],
            array_values($this->itemColumns),
            ['Tổng thu nhập', 'Thu nhập miễn thuế', 'Thu nhập chịu thuế', 'Bảo hiểm người lao động', 'Giảm trừ gia cảnh', 'Thu nhập tính thuế', 'Thuế TNCN',
                'Khấu trừ sau thuế', 'Thực lĩnh', 'Bảo hiểm doanh nghiệp', 'Kinh phí công đoàn', 'Chi phí công ty'],
        );
    }

    /** Chống formula injection: thêm dấu nháy đơn trước ký tự mở đầu nguy hiểm. */
    public static function safe(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return $text !== '' && preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }

    /** @param Collection<int, PayrollLine> $lines đã nạp items @return Collection<int, array<int, string>> */
    public static function rows(Collection $lines, array $itemColumns): Collection
    {
        $m = fn (PayrollLine $l, string $c) => (string) $l->money($c);

        return $lines->values()->map(function (PayrollLine $l, int $i) use ($itemColumns, $m) {
            $byCode = $l->items->keyBy('code');

            return array_merge(
                [(string) ($i + 1), self::safe($l->employee_code), self::safe($l->employee_name), self::safe($l->team_name), self::safe($l->position_title),
                    self::safe(EmployeeContract::TYPES[$l->contract_type] ?? $l->contract_type), (string) $l->standard_days, (string) $l->paid_days,
                    (string) $l->ot_hours_normal, (string) $l->ot_hours_rest, (string) $l->ot_hours_holiday, $m($l, 'base_salary'), $m($l, 'base_pay'), $m($l, 'ot_pay'), $m($l, 'night_pay')],
                collect(array_keys($itemColumns))->map(fn ($code) => $byCode->has($code) ? (string) $byCode[$code]->money() : '')->all(),
                [$m($l, 'gross'), $m($l, 'exempt_income'), $m($l, 'taxable_income'), $m($l, 'insurance_employee'), $m($l, 'family_deduction'), $m($l, 'assessable_income'),
                    $m($l, 'pit'), $m($l, 'deductions_after_tax'), $m($l, 'net'), $m($l, 'insurance_employer'), $m($l, 'union_fund'), $m($l, 'total_cost')],
            );
        });
    }
}
