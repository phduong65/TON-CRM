<?php

namespace App\Services\Hr\Inbox;

use Carbon\CarbonImmutable;

final class HrTask
{
    public const SEVERITIES = ['urgent' => 'Gấp', 'action' => 'Cần xử lý', 'watch' => 'Theo dõi'];

    public function __construct(
        public readonly string $key,
        public readonly string $type,
        public readonly string $severity,
        public readonly string $title,
        public readonly string $description,
        public readonly string $basis,
        public readonly ?int $employeeId = null,
        public readonly ?string $employeeCode = null,
        public readonly ?string $employeeName = null,
        public readonly ?string $teamName = null,
        public readonly ?int $branchId = null,
        public readonly ?string $branchName = null,
        public readonly ?CarbonImmutable $dueDate = null,
        public readonly ?string $actionUrl = null,
        public readonly ?string $actionLabel = null,
        public readonly ?string $actionPermission = null,
        public readonly ?int $teamId = null,
    ) {}

    public function withoutAction(): self
    {
        return new self($this->key, $this->type, $this->severity, $this->title, $this->description, $this->basis,
            $this->employeeId, $this->employeeCode, $this->employeeName, $this->teamName, $this->branchId, $this->branchName,
            $this->dueDate, null, null, $this->actionPermission, $this->teamId);
    }

    /** Số ngày tới hạn: âm = quá hạn; null nếu không có hạn. */
    public function daysLeft(CarbonImmutable $today): ?int
    {
        return $this->dueDate ? (int) $today->startOfDay()->diffInDays($this->dueDate->startOfDay(), false) : null;
    }

    public function severityLabel(): string
    {
        return self::SEVERITIES[$this->severity] ?? $this->severity;
    }
}
