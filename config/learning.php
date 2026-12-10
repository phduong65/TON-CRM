<?php

return [
    // Danh mục khóa học.
    'categories' => [
        'onboarding' => 'Hội nhập',
        'service' => 'Nghiệp vụ phục vụ',
        'bar' => 'Pha chế, bar',
        'kitchen' => 'Bếp',
        'safety' => 'An toàn, vệ sinh',
        'security' => 'An ninh',
        'soft_skills' => 'Kỹ năng mềm',
        'compliance' => 'Nội quy, tuân thủ',
        'other' => 'Khác',
    ],

    // Chỉ cho phép nhúng video từ các host này.
    'video_hosts' => ['youtube.com', 'youtu.be', 'vimeo.com', 'drive.google.com'],

    // Tệp bài học (KB) và ảnh bìa (KB).
    'lesson_file_max_kb' => 20480,
    'cover_max_kb' => 2048,
    'lesson_file_extensions' => ['pdf', 'docx', 'pptx', 'xlsx'],
];
