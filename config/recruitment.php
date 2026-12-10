<?php

return [
    // Thời gian lưu hồ sơ ứng viên (tháng) trước khi nhắc xoá/ẩn danh. Ghi đè: Setting 'recruitment.retention_months'.
    'retention_months' => 12,

    // Hồ sơ (CV) nộp qua cổng công khai.
    'cv_max_kb' => 5120,
    'cv_extensions' => ['pdf', 'docx'],
    'cv_mimetypes' => [
        'application/pdf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ],

    // Chống bot: form nộp nhanh hơn số giây này bị từ chối.
    'min_fill_seconds' => 3,

    // Biểu thức chính quy (không phân biệt hoa/thường) cho từ ngữ cần rà soát trong tin tuyển dụng.
    // Để trống chờ pháp chế cung cấp danh sách.
    'review_terms' => [],

    // Nguồn ứng viên.
    'sources' => [
        'portal' => 'Cổng tuyển dụng',
        'fanpage' => 'Fanpage',
        'zalo' => 'Zalo',
        'referral' => 'Giới thiệu',
        'job_board' => 'Trang tuyển dụng',
        'walk_in' => 'Đến trực tiếp',
        'import' => 'Nhập từ file',
        'other' => 'Khác',
    ],
];
