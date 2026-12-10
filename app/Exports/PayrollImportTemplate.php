<?php

namespace App\Exports;

/** File mẫu nhập tay hằng tháng: KPI%, thưởng, tạm ứng, bồi thường theo mã nhân viên. */
class PayrollImportTemplate extends HrReceiptExport
{
    public const HEADINGS = ['employee_code', 'kpi_pct', 'bonus', 'advance', 'compensation'];

    public function headings(): array
    {
        return self::HEADINGS;
    }
}
