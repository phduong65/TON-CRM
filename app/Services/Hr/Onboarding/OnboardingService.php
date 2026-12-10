<?php

namespace App\Services\Hr\Onboarding;

use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\Onboarding;
use App\Models\OnboardingTask;
use App\Models\OnboardingTemplate;
use App\Models\Setting;
use App\Models\User;
use App\Services\Hr\HrAccess;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Luồng hội nhập nhân sự mới: chọn mẫu, chụp checklist, hoàn thành việc, đếm tiến độ. */
class OnboardingService
{
    public const OWNER_KEYS = ['hr_owner_user_id', 'manager_user_id', 'it_owner_user_id', 'buddy_employee_id'];

    /** Vai trò -> cột người phụ trách trên onboardings. */
    private const ROLE_COLUMNS = ['hr' => 'hr_owner_user_id', 'manager' => 'manager_user_id', 'it' => 'it_owner_user_id', 'buddy' => 'buddy_employee_id'];

    /**
     * Mẫu phù hợp nhất cho nhân viên: đang bật, đúng chi nhánh hoặc chung, phạm vi khớp.
     * Ưu tiên cụ thể: chức danh > phòng > loại lao động > chung; hoà thì sort_order nhỏ.
     *
     * @param  Collection<int, OnboardingTemplate>|null  $templates  danh sách đã nạp sẵn (tránh query lặp khi duyệt nhiều nhân viên)
     */
    public function matchTemplate(Employee $employee, ?Collection $templates = null): ?OnboardingTemplate
    {
        $templates ??= $this->activeTemplates();
        $best = null;
        foreach ($templates as $template) {
            if ($template->branch_id !== null && (int) $template->branch_id !== (int) $employee->branch_id) {
                continue;
            }
            if (! $this->scopeMatches($template, $employee)) {
                continue;
            }
            if ($best === null || $template->specificity() > $best->specificity()) {
                $best = $template;
            }
        }

        return $best;
    }

    /** @return Collection<int, OnboardingTemplate> */
    public function activeTemplates(): Collection
    {
        return OnboardingTemplate::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
    }

    private function scopeMatches(OnboardingTemplate $template, Employee $employee): bool
    {
        $scope = $template->scope ?? [];
        $checks = [
            'position_ids' => $employee->position_id,
            'team_ids' => $employee->team_id,
            'employment_types' => $employee->employment_type,
        ];
        foreach ($checks as $key => $value) {
            $allowed = $scope[$key] ?? [];
            if (! empty($allowed) && ! in_array($value, $allowed, false)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Người phụ trách mặc định. hr = người thao tác nếu có quyền bắt đầu hội nhập;
     * manager = team_leader cùng phòng, không có thì manager cùng chi nhánh; it để trống. Tối đa 2 query.
     *
     * @return array{hr_owner_user_id: ?int, manager_user_id: ?int, it_owner_user_id: ?int, buddy_employee_id: ?int}
     */
    public function defaultOwners(Employee $employee, ?User $actor = null): array
    {
        $hr = $actor && $actor->can('start-onboarding') ? $actor->id : null;
        $candidates = fn (string $role) => User::query()->whereHas('roles', fn ($q) => $q->where('name', $role))->where('status', 'active')
            ->where('users.id', '!=', (int) $employee->user_id)->orderBy('users.id');

        $manager = null;
        if ($employee->team_id) {
            $manager = $candidates('team_leader')->whereHas('employee', fn ($q) => $q->where('team_id', $employee->team_id)->where('is_active', true))->value('users.id');
        }
        $manager ??= $candidates('manager')->whereHas('employee', fn ($q) => $q->where('branch_id', $employee->branch_id)->where('is_active', true))->value('users.id');

        return ['hr_owner_user_id' => $hr, 'manager_user_id' => $manager ? (int) $manager : null, 'it_owner_user_id' => null, 'buddy_employee_id' => null];
    }

    /** Ngày kết thúc thử việc: hợp đồng thử việc đang hiệu lực, không có thì ngày bắt đầu + số ngày thử việc mặc định. */
    public function probationEnd(Employee $employee, Carbon $start): Carbon
    {
        $end = EmployeeContract::query()->where('employee_id', $employee->id)->where('type', 'probation')
            ->whereNull('terminated_on')->whereNotNull('ends_on')->where('ends_on', '>=', $start->toDateString())
            ->orderByDesc('starts_on')->value('ends_on');
        if ($end) {
            return Carbon::parse($end)->startOfDay();
        }
        $days = (int) Setting::getValue('onboarding_default_probation_days', config('onboarding.default_probation_days', 60));

        return $start->copy()->startOfDay()->addDays(max(0, $days));
    }

    /** Bắt đầu hội nhập: chụp từng việc của mẫu thành việc riêng của người mới. */
    public function start(Employee $employee, OnboardingTemplate $template, array $owners, Carbon $start, User $actor): Onboarding
    {
        return DB::transaction(function () use ($employee, $template, $owners, $start, $actor) {
            $record = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            if (Onboarding::query()->where('employee_id', $record->id)->whereIn('status', ['active', 'completed'])->exists()) {
                throw ValidationException::withMessages(['employee_id' => 'Nhân viên này đã có hành trình hội nhập.']);
            }
            $templateTasks = $template->tasks()->get();
            if ($templateTasks->isEmpty()) {
                throw ValidationException::withMessages(['template_id' => 'Mẫu này chưa có công việc nào.']);
            }

            $owners = array_intersect_key($owners, array_flip(self::OWNER_KEYS)) + ['hr_owner_user_id' => null, 'manager_user_id' => null, 'it_owner_user_id' => null, 'buddy_employee_id' => null];
            $start = $start->copy()->startOfDay();
            $onboarding = Onboarding::create($owners + [
                'employee_id' => $record->id, 'template_id' => $template->id, 'template_name' => $template->name, 'start_date' => $start->toDateString(),
                'status' => 'active', 'total_tasks' => $templateTasks->count(), 'done_tasks' => 0, 'started_by' => $actor->id,
            ]);

            $buddyUserId = $owners['buddy_employee_id'] ? Employee::withTrashed()->whereKey($owners['buddy_employee_id'])->value('user_id') : null;
            $assignees = ['hr' => $owners['hr_owner_user_id'], 'manager' => $owners['manager_user_id'], 'it' => $owners['it_owner_user_id'], 'buddy' => $buddyUserId, 'self' => $record->user_id];
            $probationEnd = $templateTasks->contains('due_anchor', 'probation_end') ? $this->probationEnd($record, $start) : null;

            $now = now();
            $rows = $templateTasks->map(function ($task) use ($onboarding, $start, $probationEnd, $assignees, $now) {
                $anchor = $task->due_anchor === 'probation_end' ? $probationEnd : $start;

                return [
                    'onboarding_id' => $onboarding->id, 'template_task_id' => $task->id, 'phase' => $task->phase, 'title' => $task->title,
                    'description' => $task->description, 'assignee_type' => $task->assignee_role, 'is_required' => $task->is_required,
                    'action_route' => $task->action_route, 'sort_order' => $task->sort_order, 'assignee_user_id' => $assignees[$task->assignee_role] ?? null,
                    'due_date' => $anchor->copy()->addDays((int) $task->due_offset_days)->toDateString(), 'created_at' => $now, 'updated_at' => $now,
                ];
            })->all();
            OnboardingTask::insert($rows);

            activity()->performedOn($onboarding)->causedBy($actor)
                ->withProperties(['employee' => $record->code, 'template' => $template->name, 'tasks' => count($rows), 'start_date' => $start->toDateString()])->log('started_onboarding');

            return $onboarding;
        });
    }

    /** Tự bắt đầu khi mẫu khớp và bật auto_start. Trả null nếu không có gì để làm. */
    public function autoStart(Employee $employee, User $actor): ?Onboarding
    {
        $template = $this->matchTemplate($employee);
        if (! $template || ! $template->auto_start) {
            return null;
        }
        if (Onboarding::query()->where('employee_id', $employee->id)->whereIn('status', ['active', 'completed'])->exists()) {
            return null;
        }

        return $this->start($employee, $template, $this->defaultOwners($employee, $actor), $employee->joined_at ? Carbon::parse($employee->joined_at) : today(), $actor);
    }

    /** Đổi người phụ trách: gán lại việc CHƯA xong của vai trò bị đổi. */
    public function updateOwners(Onboarding $onboarding, array $owners, ?User $actor = null): Onboarding
    {
        return DB::transaction(function () use ($onboarding, $owners, $actor) {
            $record = Onboarding::query()->lockForUpdate()->findOrFail($onboarding->id);
            if ($record->status !== 'active') {
                throw ValidationException::withMessages(['status' => 'Chỉ đổi được người phụ trách khi hội nhập đang chạy.']);
            }
            $changed = [];
            foreach (self::ROLE_COLUMNS as $role => $column) {
                if (! array_key_exists($column, $owners)) {
                    continue;
                }
                $new = $owners[$column] ? (int) $owners[$column] : null;
                if ($new === ($record->{$column} ? (int) $record->{$column} : null)) {
                    continue;
                }
                $record->{$column} = $new;
                $userId = $role === 'buddy' ? ($new ? Employee::withTrashed()->whereKey($new)->value('user_id') : null) : $new;
                OnboardingTask::query()->where('onboarding_id', $record->id)->where('assignee_type', $role)->whereNull('done_at')->update(['assignee_user_id' => $userId]);
                $changed[] = $column;
            }
            if ($changed) {
                $record->save();
                activity()->performedOn($record)->causedBy($actor)->withProperties(['changed' => $changed])->log('updated_onboarding_owners');
            }

            return $record;
        });
    }

    public function cancel(Onboarding $onboarding, User $actor, string $reason): Onboarding
    {
        return DB::transaction(function () use ($onboarding, $actor, $reason) {
            $record = Onboarding::query()->lockForUpdate()->findOrFail($onboarding->id);
            if ($record->status !== 'active') {
                throw ValidationException::withMessages(['status' => 'Chỉ huỷ được hội nhập đang chạy.']);
            }
            $record->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 500)]);
            activity()->performedOn($record)->causedBy($actor)->withProperties(['reason' => $reason])->log('cancelled_onboarding');

            return $record;
        });
    }

    /** Đánh dấu xong một việc. Gọi lại trên việc đã xong thì không làm gì. */
    public function complete(OnboardingTask $task, User $user, ?string $note = null): OnboardingTask
    {
        return DB::transaction(function () use ($task, $user, $note) {
            $record = OnboardingTask::query()->lockForUpdate()->findOrFail($task->id);
            $onboarding = Onboarding::query()->lockForUpdate()->findOrFail($record->onboarding_id);
            $this->assertOpen($onboarding);
            if ($record->done_at !== null) {
                return $record;
            }
            $record->update(['done_at' => now(), 'done_by' => $user->id] + ($note !== null && $note !== '' ? ['note' => $note] : []));
            $this->recount($onboarding);
            activity()->performedOn($onboarding)->causedBy($user)->withProperties(['task' => $record->title, 'task_id' => $record->id])->log('completed_onboarding_task');

            return $record;
        });
    }

    public function reopen(OnboardingTask $task, User $user): OnboardingTask
    {
        return DB::transaction(function () use ($task, $user) {
            $record = OnboardingTask::query()->lockForUpdate()->findOrFail($task->id);
            $onboarding = Onboarding::query()->lockForUpdate()->findOrFail($record->onboarding_id);
            $this->assertOpen($onboarding);
            if ($record->done_at === null) {
                return $record;
            }
            $record->update(['done_at' => null, 'done_by' => null]);
            $this->recount($onboarding);
            activity()->performedOn($onboarding)->causedBy($user)->withProperties(['task' => $record->title, 'task_id' => $record->id])->log('reopened_onboarding_task');

            return $record;
        });
    }

    private function assertOpen(Onboarding $onboarding): void
    {
        if ($onboarding->status === 'cancelled') {
            throw ValidationException::withMessages(['task' => 'Hành trình hội nhập này đã bị huỷ.']);
        }
    }

    /** Tính lại số việc xong và trạng thái (đủ việc bắt buộc thì hoàn tất; mở lại việc bắt buộc thì chạy lại). */
    private function recount(Onboarding $onboarding): void
    {
        $counts = OnboardingTask::query()->where('onboarding_id', $onboarding->id)
            ->selectRaw('count(*) as total, sum(case when done_at is not null then 1 else 0 end) as done, sum(case when is_required = 1 then 1 else 0 end) as required, sum(case when is_required = 1 and done_at is null then 1 else 0 end) as required_open')
            ->first();
        $onboarding->total_tasks = (int) $counts->total;
        $onboarding->done_tasks = (int) $counts->done;
        if ((int) $counts->required > 0 && (int) $counts->required_open === 0) {
            if ($onboarding->status === 'active') {
                $onboarding->status = 'completed';
                $onboarding->completed_at = now();
            }
        } elseif ($onboarding->status === 'completed') {
            $onboarding->status = 'active';
            $onboarding->completed_at = null;
        }
        $onboarding->save();
    }

    /** M13 gọi sau khi cấp tài khoản: điền người phụ trách cho việc của chính người mới còn trống. */
    public function syncSelfAssignee(Employee $employee): int
    {
        if (! $employee->user_id) {
            return 0;
        }

        return OnboardingTask::query()->where('assignee_type', 'self')->whereNull('assignee_user_id')->whereNull('done_at')
            ->whereIn('onboarding_id', Onboarding::query()->where('employee_id', $employee->id)->where('status', 'active')->select('id'))
            ->update(['assignee_user_id' => $employee->user_id]);
    }

    /** Người phụ trách việc đó tick được; HR/quản lý trong phạm vi chi nhánh tick được mọi việc. */
    public function canComplete(User $user, OnboardingTask $task): bool
    {
        if ($user->can('complete-onboarding-tasks') && $task->assignee_user_id !== null && (int) $task->assignee_user_id === (int) $user->id) {
            return true;
        }
        $task->loadMissing('onboarding.employee');

        return app(HrAccess::class)->manages($user, $task->onboarding?->employee?->branch_id ? (int) $task->onboarding->employee->branch_id : null, 'start-onboarding');
    }
}
