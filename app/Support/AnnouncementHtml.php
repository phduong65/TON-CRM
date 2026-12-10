<?php

namespace App\Support;

use App\Services\Hr\ContractHtmlSanitizer;

/** Lọc HTML nội dung thông báo: cùng bộ lọc với văn bản hợp đồng (định dạng từ thanh công cụ soạn thảo), giữ liên kết http/https an toàn. */
class AnnouncementHtml
{
    public static function clean(string $html): string
    {
        return (new ContractHtmlSanitizer(announcement: true))->clean($html);
    }
}
