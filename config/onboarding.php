<?php

return [
    // Route được phép làm nút hành động của một việc hội nhập (route => [nhãn nút, quyền cần có]).
    // M13: thêm 'staff-accounts.index'.
    'action_routes' => [
        'assets.index' => ['label' => 'Mở Thiết bị, tài sản', 'permission' => 'view-assets'],
        'hr-contracts.index' => ['label' => 'Mở Hợp đồng', 'permission' => 'view-employee-contracts'],
        'hr-profiles.index' => ['label' => 'Mở Hồ sơ nhân sự', 'permission' => 'view-hr-profiles'],
        'hr-document-matrix.index' => ['label' => 'Mở Hồ sơ giấy tờ', 'permission' => 'view-document-compliance'],
        'hr-documents.index' => ['label' => 'Mở Kho tài liệu', 'permission' => 'view-documents'],
        'shift-schedules.index' => ['label' => 'Mở Xếp ca', 'permission' => 'view-shift-schedules'],
        'staff-accounts.index' => ['label' => 'Mở Tài khoản nhân viên', 'permission' => 'provision-staff-accounts'],
    ],

    // Số ngày thử việc mặc định khi nhân viên chưa có hợp đồng thử việc (setting onboarding_default_probation_days).
    'default_probation_days' => 60,
];
