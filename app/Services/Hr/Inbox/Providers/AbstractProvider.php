<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\Employee;
use App\Services\Hr\Inbox\Contracts\HrAlertProvider;
use App\Services\Hr\Inbox\HrInboxContext;
use App\Services\Hr\Inbox\HrTask;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

abstract class AbstractProvider implements HrAlertProvider
{
    /** Quan hệ cần nạp trước để dựng thẻ (số query cố định). */
    protected const EMPLOYEE_WITH = ['employee:id,code,name,team_id,branch_id', 'employee.team:id,name', 'employee.branch:id,name'];

    protected const PERSON_WITH = ['team:id,name', 'branch:id,name'];

    protected string $type = '';

    protected string $label = '';

    protected string $category = 'contract';

    protected bool $enabled = true;

    /** @var array<string, mixed> */
    protected array $params = [];

    /** @var array<string, array{label: string, rules: string}> */
    protected array $rules = [];

    public function type(): string
    {
        return $this->type;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function category(): string
    {
        return $this->category;
    }

    public function requiredPermission(): ?string
    {
        return null;
    }

    public function defaults(): array
    {
        return ['enabled' => $this->enabled, 'params' => $this->params];
    }

    public function paramRules(): array
    {
        return $this->rules;
    }

    /** Subquery id nhân viên đang làm việc trong phạm vi. */
    protected function activeIds(HrInboxContext $ctx): Builder
    {
        return Employee::query()->whereIn('id', $ctx->employeeIds)->where('is_active', true)->select('id');
    }

    protected function day(mixed $value): ?CarbonImmutable
    {
        return $value ? CarbonImmutable::parse($value)->startOfDay() : null;
    }

    protected function task(string $key, string $severity, string $title, string $description, string $basis, ?Employee $employee = null, ?CarbonImmutable $due = null, ?array $action = null, ?int $teamId = null, ?string $teamName = null, ?int $branchId = null, ?string $branchName = null): HrTask
    {
        // $action = [routeName, routeParams, label, permission]
        return new HrTask(
            key: $key, type: $this->type, severity: $severity, title: $title, description: $description, basis: $basis,
            employeeId: $employee?->id, employeeCode: $employee?->code, employeeName: $employee?->name,
            teamName: $teamName ?? $employee?->team?->name, branchId: $branchId ?? $employee?->branch_id,
            branchName: $branchName ?? $employee?->branch?->name, dueDate: $due,
            actionUrl: $action ? route($action[0], $action[1] ?? []) : null,
            actionLabel: $action[2] ?? null, actionPermission: $action[3] ?? null, teamId: $teamId ?? $employee?->team_id,
        );
    }
}
