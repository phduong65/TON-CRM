<?php

namespace App\Services\Hr\Inbox;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class HrInboxContext
{
    /**
     * @param  Builder  $employeeIds  subquery chọn id nhân viên trong phạm vi user
     * @param  array<int,int>|null  $branchIds  null = mọi chi nhánh
     * @param  array<string,mixed>  $params
     */
    public function __construct(
        public readonly User $user,
        public readonly Builder $employeeIds,
        public readonly ?array $branchIds,
        public readonly CarbonImmutable $today,
        public readonly array $params = [],
    ) {}

    public function withParams(array $params): self
    {
        return new self($this->user, $this->employeeIds, $this->branchIds, $this->today, $params);
    }

    public function param(string $key, mixed $default = null): mixed
    {
        return $this->params[$key] ?? $default;
    }
}
