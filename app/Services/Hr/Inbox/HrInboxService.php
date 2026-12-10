<?php

namespace App\Services\Hr\Inbox;

use App\Models\HrAlertRule;
use App\Models\HrTaskResolution;
use App\Models\User;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Inbox\Contracts\HrAlertProvider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Gom việc cần xử lý từ các provider. Chỉ memoize trong 1 instance/request, không cache chéo request.
 */
class HrInboxService
{
    /** Tiền tố của task key => type của provider tạo ra nó (dùng cho find()). */
    public const KEY_PREFIXES = [
        'contract_expiring' => 'contract_expiring', 'contract_expired' => 'contract_expired_unrenewed',
        'probation' => 'probation_overrun', 'leave_pending' => 'leave_pending_overdue', 'annual_leave' => 'annual_leave_low',
        'missing_docs' => 'missing_documents', 'birthday' => 'birthday', 'over_quota' => 'team_over_quota',
        'late' => 'late_repeated', 'resigned_ts' => 'resigned_timesheet_open', 'schedule_missing' => 'schedule_missing',
        'recurring' => 'recurring', 'no_contract' => 'active_without_contract', 'resigned_contract' => 'resigned_contract_open',
        'overtime_cap' => 'overtime_cap', 'next_indefinite' => 'next_contract_must_be_indefinite', 'contract_mismatch' => 'contract_type_mismatch',
        'asset_return' => 'resigned_holding_assets', 'asset_renewal' => 'asset_renewal_due',
        'onboarding_overdue' => 'onboarding_task_overdue', 'onboarding_missing' => 'new_hire_without_onboarding',
        'account_open' => 'resigned_account_open', 'payroll_params' => 'payroll_params_unverified',
        'staffing_pending' => 'staffing_sheet_pending', 'insured_below_min' => 'insured_below_minimum', 'contract_changed' => 'contract_changed_mid_month',
        'payroll_mismatch' => 'payroll_attendance_mismatch', 'payslip_question' => 'payslip_question_open', 'payout_pending' => 'payout_pending',
        'insurance_c12' => 'insurance_c12_mismatch', 'insurance_debt' => 'insurance_debt', 'insurance_change' => 'insurance_change_unreported',
        'part_time_insurance' => 'part_time_insurance_required',
        // M8 Tuyển dụng, M11 Đào tạo (provider có thể chưa tồn tại — providers() bỏ qua class chưa có)
        'cand_pending' => 'candidate_pending_review', 'offer_overdue' => 'offer_reply_overdue', 'hire_unconverted' => 'accepted_not_converted',
        'req_overdue' => 'requisition_overdue', 'req_wording' => 'requisition_wording_review', 'cand_retention' => 'candidate_retention',
        'portal_policy' => 'portal_without_policy', 'course_overdue' => 'mandatory_course_overdue', 'quiz_grading' => 'quiz_pending_grading',
    ];

    private ?Collection $rules = null;

    /** @var array<int, Collection> */
    private array $memo = [];

    /** @return array<string, HrAlertProvider> type => provider */
    public function providers(): array
    {
        $list = [];
        foreach (config('hr-inbox.providers', []) as $class) {
            if (! class_exists($class)) {
                continue;
            }
            $provider = app($class);
            $list[$provider->type()] = $provider;
        }

        return $list;
    }

    /**
     * Danh sách quyền (đã sắp xếp, không trùng) mà user đang có trong số requiredPermission() của các provider đang bật.
     * Dùng để khoá cache theo bộ quyền (HrInboxNotifier).
     *
     * @return list<string>
     */
    public function gatingPermissionsFor(User $user): array
    {
        $perms = [];
        foreach ($this->providers() as $provider) {
            $required = $provider->requiredPermission();
            if ($required !== null && $this->effective($provider)['enabled'] && $user->can($required)) {
                $perms[$required] = true;
            }
        }
        $keys = array_keys($perms);
        sort($keys);

        return $keys;
    }

    /** @return array{enabled: bool, params: array<string, mixed>} */
    public function effective(HrAlertProvider $provider): array
    {
        $this->rules ??= HrAlertRule::query()->get()->keyBy('type');
        $defaults = $provider->defaults();
        $rule = $this->rules->get($provider->type());
        if (! $rule) {
            return $defaults;
        }

        return [
            'enabled' => (bool) $rule->is_enabled,
            'params' => array_merge($defaults['params'], array_intersect_key($rule->params ?? [], $defaults['params'])),
        ];
    }

    public function context(User $user, array $params = []): HrInboxContext
    {
        return new HrInboxContext(
            $user,
            app(HrAccess::class)->employees($user)->select('id'),
            $user->can('manage-hr-all-branches') ? null : [(int) ($user->employee?->branch_id ?? 0)],
            CarbonImmutable::today(),
            $params,
        );
    }

    /** Toàn bộ việc đang phát sinh (chưa lọc, kể cả đã xử lý), đã ẩn nút hành động nếu thiếu quyền. */
    public function allTasks(User $user): Collection
    {
        if (isset($this->memo[$user->id])) {
            return $this->memo[$user->id];
        }

        return $this->memo[$user->id] = $this->gather($user, $this->providers());
    }

    private function gather(User $user, array $providers, array $extraParams = []): Collection
    {
        $tasks = collect();
        foreach ($providers as $provider) {
            $conf = $this->effective($provider);
            if (! $conf['enabled']) {
                continue;
            }
            $required = $provider->requiredPermission();
            if ($required !== null && ! $user->can($required)) {
                continue;
            }
            foreach ($provider->collect($this->context($user, $extraParams + $conf['params'])) as $task) {
                if ($task->actionPermission && $task->actionUrl && ! $user->can($task->actionPermission)) {
                    $task = $task->withoutAction();
                }
                $tasks[$task->key] = $task;
            }
        }

        return $tasks->values();
    }

    public function find(User $user, string $key): ?HrTask
    {
        $prefix = explode(':', $key, 2)[0];
        $type = self::KEY_PREFIXES[$prefix] ?? null;
        $provider = $type ? ($this->providers()[$type] ?? null) : null;

        // Việc định kỳ: cho phép đóng cả lần đến hạn kế tiếp dù chưa vào cửa sổ nhắc
        return $provider ? $this->gather($user, [$type => $provider], $type === 'recurring' ? ['include_upcoming' => true] : [])->firstWhere('key', $key) : null;
    }

    /**
     * Lần đến hạn tiếp theo của từng việc định kỳ (kể cả chưa vào cửa sổ nhắc), sắp theo hạn.
     *
     * @return Collection<int, HrTask>
     */
    public function recurringUpcoming(User $user): Collection
    {
        $provider = $this->providers()['recurring'] ?? null;
        if (! $provider) {
            return collect();
        }
        $conf = $this->effective($provider);
        if (! $conf['enabled']) {
            return collect();
        }
        $tasks = collect($provider->collect($this->context($user, ['include_upcoming' => true] + $conf['params'])))
            ->map(fn (HrTask $t) => ($t->actionPermission && $t->actionUrl && ! $user->can($t->actionPermission)) ? $t->withoutAction() : $t);

        return $tasks->sortBy(fn (HrTask $t) => $t->dueDate?->timestamp ?? PHP_INT_MAX)->values();
    }

    /**
     * @param  array{due?: ?string, category?: ?string, type?: ?string, team_id?: ?int, status?: ?string, search?: ?string, sort?: ?string}  $filters
     * @return Collection<int, array{task: HrTask, resolution: ?HrTaskResolution}>
     */
    public function tasks(User $user, array $filters = []): Collection
    {
        $today = CarbonImmutable::today();
        $categories = collect($this->providers())->map(fn ($p) => $p->category());
        $items = $this->withResolutions($this->allTasks($user));

        $status = $filters['status'] ?? 'open';
        $due = $filters['due'] ?? 'all';
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));

        $items = $items->filter(function (array $i) use ($filters, $categories, $status, $due, $search, $today) {
            $t = $i['task'];
            if ($status === 'open' && $i['resolution']) {
                return false;
            }
            if ($status === 'resolved' && ! $i['resolution']) {
                return false;
            }
            if (! empty($filters['category']) && ($categories[$t->type] ?? null) !== $filters['category']) {
                return false;
            }
            if (! empty($filters['type']) && $t->type !== $filters['type']) {
                return false;
            }
            if (! empty($filters['team_id']) && (int) $t->teamId !== (int) $filters['team_id']) {
                return false;
            }
            if ($search !== '' && ! str_contains(mb_strtolower($t->title.' '.$t->employeeName.' '.$t->employeeCode.' '.$t->teamName), $search)) {
                return false;
            }

            return $this->inDueBucket($t->daysLeft($today), $due);
        });

        $rank = ['urgent' => 0, 'action' => 1, 'watch' => 2];
        $sort = $filters['sort'] ?? 'severity';
        $dueKey = fn (array $i) => $i['task']->dueDate?->timestamp ?? PHP_INT_MAX;

        return $items->sort(function (array $a, array $b) use ($sort, $rank, $dueKey) {
            return match ($sort) {
                'employee' => [$a['task']->employeeName ?? $a['task']->title, $dueKey($a)] <=> [$b['task']->employeeName ?? $b['task']->title, $dueKey($b)],
                'due' => [$dueKey($a), $rank[$a['task']->severity]] <=> [$dueKey($b), $rank[$b['task']->severity]],
                default => [$rank[$a['task']->severity], $dueKey($a), $a['task']->key] <=> [$rank[$b['task']->severity], $dueKey($b), $b['task']->key],
            };
        })->values();
    }

    private function inDueBucket(?int $days, string $due): bool
    {
        return match ($due) {
            'overdue' => $days !== null && $days < 0,
            '7' => $days !== null && $days >= 0 && $days <= 7,
            '14' => $days !== null && $days >= 0 && $days <= 14,
            '30' => $days !== null && $days >= 0 && $days <= 30,
            'later' => $days === null || $days > 30,
            default => true,
        };
    }

    /** @return array{urgent: int, action: int, watch: int, resolved: int, total: int} */
    public function summary(User $user): array
    {
        $items = $this->withResolutions($this->allTasks($user));
        $open = $items->filter(fn ($i) => ! $i['resolution']);

        return [
            'urgent' => $open->where('task.severity', 'urgent')->count(),
            'action' => $open->where('task.severity', 'action')->count(),
            'watch' => $open->where('task.severity', 'watch')->count(),
            'resolved' => $items->count() - $open->count(),
            'total' => $items->count(),
        ];
    }

    /** @return Collection<int, array{task: HrTask, resolution: ?HrTaskResolution}> */
    public function withResolutions(Collection $tasks): Collection
    {
        $resolutions = collect();
        foreach ($tasks->pluck('key')->chunk(500) as $keys) {
            $resolutions = $resolutions->concat(HrTaskResolution::query()->whereIn('task_key', $keys->all())->get());
        }
        $resolutions = $resolutions->keyBy('task_key');

        return $tasks->map(fn (HrTask $t) => ['task' => $t, 'resolution' => $resolutions->get($t->key)]);
    }
}
