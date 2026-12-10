<?php

namespace App\Exports;

class AssetsExport extends HrReceiptExport
{
    public function headings(): array
    {
        return ['Mã tài sản', 'Tên tài sản', 'Nhóm', 'Loại', 'Chi nhánh', 'Trạng thái', 'Ngày mua', 'Nguyên giá', 'Giá trị còn lại', 'Người đang giữ', 'Serial', 'Nhà cung cấp', 'Tình trạng', 'Gói dịch vụ', 'Số lượt cấp', 'Ngày gia hạn'];
    }
}
