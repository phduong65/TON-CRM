<?php

namespace App\Services\Hr\Inbox\Contracts;

use App\Services\Hr\Inbox\HrInboxContext;
use App\Services\Hr\Inbox\HrTask;

interface HrAlertProvider
{
    public function type(): string;

    public function label(): string;

    /** contract|leave|attendance|profile|org|recurring */
    public function category(): string;

    /**
     * Quyền bắt buộc để provider được chạy cho 1 user (null = không đòi thêm, provider tự lọc theo phạm vi).
     * Dùng cho dữ liệu nhạy cảm (VD tên ứng viên) để không rò sang người thiếu quyền.
     */
    public function requiredPermission(): ?string;

    /** @return array{enabled: bool, params: array<string, mixed>} */
    public function defaults(): array;

    /** @return array<string, array{label: string, rules: string}> */
    public function paramRules(): array;

    /** @return iterable<HrTask> */
    public function collect(HrInboxContext $ctx): iterable;
}
