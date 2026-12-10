<?php

namespace App\Services\Hr;

use App\Models\Branch;
use App\Models\ContractTemplate;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ContractTemplateService
{
    public function branches(User $user)
    {
        return Branch::query()->when(! $user->can('manage-hr-all-branches'), fn ($q) => $q->whereKey($user->can('view-hr-team') ? $user->employee?->branch_id : null))->orderBy('name')->get();
    }

    public function visible(User $user)
    {
        $ids = $this->branches($user)->pluck('id');

        return ContractTemplate::query()->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $ids));
    }

    public function authorize(User $user, ContractTemplate $template, bool $write = false): void
    {
        abort_unless($this->visible($user)->whereKey($template->id)->exists(), 403);
        if ($write && ! $template->branch_id) {
            abort_unless($user->can('manage-hr-all-branches'), 403);
        }
    }

    public function matches(ContractTemplate $template, Employee $employee, string $type): bool
    {
        return (! $template->branch_id || (int) $template->branch_id === (int) $employee->branch_id)
            && in_array($type, $template->type_codes, true)
            && ($template->employment_group === 'all' || $template->employment_group === ($employee->is_office ? 'office' : 'operations'))
            && (! $template->team_ids || in_array((int) $employee->team_id, array_map('intval', $template->team_ids), true))
            && (! $template->position_ids || in_array((int) $employee->position_id, array_map('intval', $template->position_ids), true));
    }

    public function choose(User $user, Employee $employee, string $type, ?int $id): ?ContractTemplate
    {
        $templates = $this->visible($user)->get();
        if ($id) {
            $template = $templates->firstWhere('id', $id);
            if (! $template || ! $this->matches($template, $employee, $type)) {
                throw ValidationException::withMessages(['template_id' => 'Mẫu không phù hợp với nhân viên, loại hợp đồng hoặc phạm vi quản lý.']);
            }

            return $template;
        }

        return $templates->filter(fn ($template) => $this->matches($template, $employee, $type))
            ->sortByDesc(fn ($template) => ($template->branch_id ? 8 : 0) + ($template->position_ids ? 4 : 0) + ($template->team_ids ? 2 : 0) + ($template->employment_group !== 'all' ? 1 : 0))->first();
    }
}
