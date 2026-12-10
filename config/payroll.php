<?php

/*
|--------------------------------------------------------------------------
| Danh sách KHOÁ tham số tính lương
|--------------------------------------------------------------------------
| File này chỉ định nghĩa khoá, nhãn, nhóm, kiểu dữ liệu và luật validate.
| KHÔNG chứa giá trị pháp lý nào: giá trị nằm trong bảng payroll_parameters,
| theo phiên bản có "hiệu lực từ ngày", căn cứ và trạng thái xác nhận.
|
| kind: money | percent | int | bool | json_brackets | json_rates | json_list
|  - percent lưu dạng chuỗi số theo đơn vị % (vd "10.5").
|  - json_rates: bản đồ khoá => giá trị; 'item' là money | percent | time; 'keys' là danh sách khoá cho phép.
|  - json_brackets: danh sách bậc [{to, rate}], bậc cuối to = null.
|  - json_list: danh sách mã (chữ thường, số, gạch dưới).
*/

$regions = ['I' => 'Vùng I', 'II' => 'Vùng II', 'III' => 'Vùng III', 'IV' => 'Vùng IV'];

return [
    // Chính sách nội bộ (không phải số pháp lý): người xác nhận phải khác người tạo.
    'require_separate_verifier' => true,

    'groups' => [
        'region' => 'Vùng và lương tối thiểu',
        'insurance' => 'Bảo hiểm và công đoàn',
        'pit' => 'Thuế thu nhập cá nhân',
        'ot' => 'Tăng ca',
        'night' => 'Ca đêm',
        'payroll' => 'Quy tắc tính lương',
        'probation' => 'Thử việc',
    ],

    'parameters' => [
        'region.minimum_wage' => ['label' => 'Lương tối thiểu tháng theo vùng', 'group' => 'region', 'kind' => 'json_rates', 'item' => 'money', 'keys' => $regions, 'unit' => 'đồng/tháng'],
        'region.minimum_hourly' => ['label' => 'Lương tối thiểu giờ theo vùng', 'group' => 'region', 'kind' => 'json_rates', 'item' => 'money', 'keys' => $regions, 'unit' => 'đồng/giờ'],

        'insurance.reference_salary' => ['label' => 'Mức lương cơ sở', 'group' => 'insurance', 'kind' => 'money', 'unit' => 'đồng/tháng', 'min' => 0],
        'insurance.cap_multiplier' => ['label' => 'Trần đóng BHXH, BHYT (số lần lương cơ sở)', 'group' => 'insurance', 'kind' => 'int', 'unit' => 'lần', 'min' => 1, 'max' => 1000],
        'insurance.bhtn_cap_multiplier' => ['label' => 'Trần đóng BHTN (số lần lương tối thiểu vùng)', 'group' => 'insurance', 'kind' => 'int', 'unit' => 'lần', 'min' => 1, 'max' => 1000],
        'insurance.employee_rates' => ['label' => 'Tỷ lệ người lao động đóng', 'group' => 'insurance', 'kind' => 'json_rates', 'item' => 'percent', 'unit' => '%',
            'keys' => ['retirement' => 'Hưu trí, tử tuất', 'health' => 'Y tế', 'unemployment' => 'Thất nghiệp']],
        'insurance.employer_rates' => ['label' => 'Tỷ lệ doanh nghiệp đóng', 'group' => 'insurance', 'kind' => 'json_rates', 'item' => 'percent', 'unit' => '%',
            'keys' => ['sickness_maternity' => 'Ốm đau, thai sản', 'retirement' => 'Hưu trí, tử tuất', 'occupational' => 'Tai nạn lao động, bệnh nghề nghiệp', 'health' => 'Y tế', 'unemployment' => 'Thất nghiệp']],
        'insurance.union_fund_rate' => ['label' => 'Tỷ lệ kinh phí công đoàn', 'group' => 'insurance', 'kind' => 'percent', 'unit' => '%', 'min' => 0, 'max' => 100],
        'insurance.unpaid_leave_skip_days' => ['label' => 'Số ngày nghỉ không lương liên tục để không đóng bảo hiểm', 'group' => 'insurance', 'kind' => 'int', 'unit' => 'ngày', 'min' => 0, 'max' => 31],
        'insurance.exempt_contract_types' => ['label' => 'Loại hợp đồng không phải đóng bảo hiểm', 'group' => 'insurance', 'kind' => 'json_list', 'unit' => 'mã loại hợp đồng'],
        'insurance.part_time_min_salary' => ['label' => 'Mức lương tối thiểu để đóng bảo hiểm với bán thời gian', 'group' => 'insurance', 'kind' => 'money', 'unit' => 'đồng/tháng', 'min' => 0],
        'insurance.c12_tolerance' => ['label' => 'Ngưỡng chênh lệch khi đối soát mẫu C12', 'group' => 'insurance', 'kind' => 'money', 'unit' => 'đồng', 'min' => 0],

        'pit.personal_deduction' => ['label' => 'Giảm trừ gia cảnh bản thân', 'group' => 'pit', 'kind' => 'money', 'unit' => 'đồng/tháng', 'min' => 0],
        'pit.dependent_deduction' => ['label' => 'Giảm trừ mỗi người phụ thuộc', 'group' => 'pit', 'kind' => 'money', 'unit' => 'đồng/tháng', 'min' => 0],
        'pit.brackets' => ['label' => 'Biểu thuế luỹ tiến từng phần', 'group' => 'pit', 'kind' => 'json_brackets', 'unit' => 'đồng/tháng và %'],
        'pit.flat_rate' => ['label' => 'Thuế suất khấu trừ một lần', 'group' => 'pit', 'kind' => 'percent', 'unit' => '%', 'min' => 0, 'max' => 100],
        'pit.flat_threshold' => ['label' => 'Ngưỡng chi trả bắt đầu khấu trừ một lần', 'group' => 'pit', 'kind' => 'money', 'unit' => 'đồng/lần', 'min' => 0],
        'pit.flat_contract_types' => ['label' => 'Loại hợp đồng áp dụng khấu trừ một lần', 'group' => 'pit', 'kind' => 'json_list', 'unit' => 'mã loại hợp đồng'],
        'pit.exempt_ot_premium' => ['label' => 'Miễn thuế phần chênh lệch làm thêm giờ', 'group' => 'pit', 'kind' => 'bool'],

        'ot.rate_normal' => ['label' => 'Tăng ca ngày thường', 'group' => 'ot', 'kind' => 'percent', 'unit' => '% lương giờ', 'min' => 0, 'max' => 1000],
        'ot.rate_rest' => ['label' => 'Tăng ca ngày nghỉ hằng tuần', 'group' => 'ot', 'kind' => 'percent', 'unit' => '% lương giờ', 'min' => 0, 'max' => 1000],
        'ot.rate_holiday' => ['label' => 'Tăng ca ngày lễ, tết', 'group' => 'ot', 'kind' => 'percent', 'unit' => '% lương giờ', 'min' => 0, 'max' => 1000],

        'night.premium_rate' => ['label' => 'Phụ cấp làm việc ban đêm', 'group' => 'night', 'kind' => 'percent', 'unit' => '% lương giờ', 'min' => 0, 'max' => 1000],
        'night.window' => ['label' => 'Khung giờ ban đêm', 'group' => 'night', 'kind' => 'json_rates', 'item' => 'time', 'keys' => ['from' => 'Từ giờ', 'to' => 'Đến giờ'], 'unit' => 'giờ:phút'],

        'payroll.rounding_unit' => ['label' => 'Đơn vị làm tròn số tiền', 'group' => 'payroll', 'kind' => 'int', 'unit' => 'đồng', 'min' => 1, 'max' => 1000000],

        'probation.min_salary_pct' => ['label' => 'Tỷ lệ tối thiểu lương thử việc so với lương chính thức', 'group' => 'probation', 'kind' => 'percent', 'unit' => '%', 'min' => 0, 'max' => 100],
    ],
];
