<?php

return [
    // Thời hạn khiếu nại (giờ) kể từ lúc phiếu phạt được duyệt (approved_at). Chỉ áp dụng khi TẠO khiếu nại.
    'window_hours' => (int) env('APPEAL_WINDOW_HOURS', 48),
];
