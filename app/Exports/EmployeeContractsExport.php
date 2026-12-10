<?php

namespace App\Exports;

class EmployeeContractsExport extends HrReceiptExport
{
    public function headings(): array
    {
        return ['Số HĐ', 'Mã nhân viên', 'Họ và tên', 'Chi nhánh', 'Loại hợp đồng', 'Chức danh', 'Phòng ban', 'Ngày lập', 'Ngày ký', 'Hiệu lực', 'Hết hạn', 'Lương HĐ', 'Lương hiệu suất', 'Tổng theo tháng', 'Lương chọn đóng BHXH', 'Tình trạng', 'Chấm dứt ngày', 'Số bản ký'];
    }
}
