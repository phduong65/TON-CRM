<?php

namespace App\Exports;

use App\Models\PayrollPayoutBatch;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

/**
 * File chuyển lương qua ngân hàng (mẫu chung). Chứa số tài khoản đã giải mã nên chỉ được dựng khi người xuất có quyền xem dữ liệu nhạy cảm
 * và chỉ để stream thẳng cho người tải (không lưu file). Mọi ô chuỗi đi qua PayrollPeriodExport::safe; riêng cột Số tiền là ô số.
 */
class PayoutBankExport extends StringValueBinder implements FromCollection, WithCustomValueBinder, WithHeadings
{
    /** Cột Số tiền (F) là ô số. */
    private const AMOUNT_COLUMN = 'F';

    public function __construct(private readonly PayrollPayoutBatch $batch) {}

    public function headings(): array
    {
        return ['STT', 'Tên người hưởng', 'Số tài khoản', 'Ngân hàng', 'Chi nhánh', 'Số tiền', 'Nội dung'];
    }

    /** @return Collection<int, array<int, int|string>> */
    public function collection(): Collection
    {
        $period = $this->batch->period;
        $label = 'Luong T'.$period->period_start->format('m/Y');
        $safe = fn ($v) => PayrollPeriodExport::safe($v);

        return $this->batch->lines()->with('employee:id,code,name')->orderBy('id')->get()->values()->map(function ($l, int $i) use ($label, $safe) {
            $code = (string) $l->employee?->code;

            return [$i + 1, $safe($l->account_holder ?: $l->employee?->name), $safe($l->bank_account), $safe($l->bank_name), $safe($l->bank_branch),
                $l->amountMoney(), $safe($label.' '.$code)];
        });
    }

    public function bindValue(Cell $cell, $value)
    {
        if (is_int($value) && $cell->getColumn() === self::AMOUNT_COLUMN && $cell->getRow() > 1) {
            $cell->setValueExplicit($value, DataType::TYPE_NUMERIC);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
