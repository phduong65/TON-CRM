<?php

namespace App\Http\Controllers;

use App\Http\Requests\StartOnboardingRequest;
use App\Http\Requests\UpdateOnboardingRequest;
use App\Models\Employee;
use App\Models\Onboarding;
use App\Models\OnboardingTask;
use App\Models\OnboardingTemplate;
use App\Models\OnboardingTemplateTask;
use App\Models\User;
use App\Services\Hr\HrAccess;
use App\Support\TableSort;
use App\Services\Hr\Onboarding\OnboardingService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OnboardingController extends Controller
{
    /** Cửa sổ "mới vào làm" cho khối Chuẩn bị hội nhập (ngày). */
    public const NEW_HIRE_DAYS = 30;

    public function index(Request $request, HrAccess $hr, OnboardingService $service)
    {
        $user = $request->user();
        $scopeIds = $hr->employees($user)->select('id');
        $status = in_array($request->query('status'), ['active', 'completed', 'cancelled', 'all'], true) ? $request->query('status') : 'active';
        $view = $request->query('view') === 'card' ? 'card' : 'list';
        $today = today()->toDateString();

        $base = Onboarding::query()->whereIn('employee_id', $scopeIds);
        $overdue = OnboardingTask::query()->whereNull('done_at')->where('due_date', '<', $today)->select('onboarding_id');
        $stats = [
            'active' => (clone $base)->where('status', 'active')->count(),
            'overdue' => (clone $base)->where('status', 'active')->whereIn('id', $overdue)->count(),
            'completed' => (clone $base)->where('status', 'completed')->count(),
        ];

        $onboardingsQuery = (clone $base)->with(['employee:id,code,name,team_id,branch_id,position_id', 'employee.team:id,name', 'hrOwner:id,name', 'manager:id,name', 'itOwner:id,name', 'buddy:id,code,name'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = '%'.mb_substr((string) $request->query('search'), 0, 100).'%';
                $q->whereHas('employee', fn ($e) => $e->where('name', 'like', $search)->orWhere('code', 'like', $search));
            })
            ->orderByDesc('start_date')->orderByDesc('id');
        TableSort::apply($onboardingsQuery, $request, [
            'employee' => fn ($q, $dir) => $q->orderBy(Employee::query()->select('name')->whereColumn('employees.id', 'onboardings.employee_id')->limit(1), $dir),
            'start_date' => 'onboardings.start_date',
            'hr_owner' => fn ($q, $dir) => $q->orderBy(User::query()->select('name')->whereColumn('users.id', 'onboardings.hr_owner_user_id')->limit(1), $dir),
            'status' => 'onboardings.status',
            'progress' => fn ($q, $dir) => $q->orderByRaw('CASE WHEN onboardings.total_tasks > 0 THEN (onboardings.done_tasks * 1.0) / onboardings.total_tasks ELSE 0 END '.$dir),
        ]);
        $onboardings = $onboardingsQuery->paginate(15)->withQueryString();

        $openTasks = OnboardingTask::query()->whereIn('onboarding_id', $onboardings->pluck('id'))->whereNull('done_at')
            ->orderBy('sort_order')->orderBy('id')->get(['id', 'onboarding_id', 'title', 'due_date', 'is_required'])->groupBy('onboarding_id');

        // Người mới chưa có hành trình (không tính hành trình đã huỷ)
        $templates = $service->activeTemplates();
        $prepare = $hr->employees($user)->where('is_active', true)->where('joined_at', '>=', today()->subDays(self::NEW_HIRE_DAYS)->toDateString())
            ->whereDoesntHave('onboardings', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->with(['team:id,name', 'position:id,name', 'branch:id,name'])->orderBy('joined_at')->limit(50)->get();
        $stats['prepare'] = $prepare->count();
        $suggested = $prepare->mapWithKeys(fn (Employee $e) => [$e->id => $service->matchTemplate($e, $templates)?->id]);

        $data = compact('onboardings', 'openTasks', 'stats', 'status', 'view', 'prepare', 'templates', 'suggested');
        if ($user->can('start-onboarding')) {
            $data += $this->ownerOptions($hr, $user);
        }

        return view('onboarding.index', $data);
    }

    /** Danh sách chọn người phụ trách: tài khoản của nhân viên trong phạm vi + tài khoản admin/HR. */
    private function ownerOptions(HrAccess $hr, User $user): array
    {
        $users = User::query()->where('status', 'active')
            ->where(fn ($q) => $q->whereIn('id', $hr->employees($user)->whereNotNull('user_id')->select('user_id'))
                ->orWhereHas('roles', fn ($r) => $r->whereIn('name', ['admin', 'hr'])))
            ->orderBy('name')->get(['id', 'name']);
        $buddies = $hr->employees($user)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']);

        return ['ownerUsers' => $users, 'buddyOptions' => $buddies];
    }

    /** Người mới được xem hành trình của chính mình; người khác cần view-onboarding trong phạm vi. */
    private function authorizeView(Request $request, Onboarding $onboarding, HrAccess $hr): void
    {
        $user = $request->user();
        $employee = $onboarding->employee;
        if ($employee && $employee->user_id !== null && (int) $employee->user_id === (int) $user->id) {
            abort_unless($user->can('view-own-onboarding') || $user->can('view-onboarding'), 403);

            return;
        }
        abort_unless($user->can('view-onboarding'), 403);
        $hr->employee($user, $employee);
    }

    public function show(Request $request, Onboarding $onboarding, HrAccess $hr, OnboardingService $service)
    {
        $onboarding->load(['employee.team:id,name', 'employee.position:id,name', 'employee.branch:id,name', 'hrOwner:id,name', 'manager:id,name', 'itOwner:id,name', 'buddy:id,code,name']);
        $this->authorizeView($request, $onboarding, $hr);
        $user = $request->user();

        $tasks = $onboarding->tasks()->with(['assignee:id,name', 'doneBy:id,name'])->get();
        $manages = $hr->manages($user, $onboarding->employee?->branch_id ? (int) $onboarding->employee->branch_id : null, 'start-onboarding');
        $open = $onboarding->status !== 'cancelled';
        $canTick = $tasks->mapWithKeys(fn (OnboardingTask $t) => [$t->id => $open && ($manages
            || ($user->can('complete-onboarding-tasks') && $t->assignee_user_id !== null && (int) $t->assignee_user_id === (int) $user->id))]);

        $data = [
            'onboarding' => $onboarding, 'phases' => $tasks->groupBy('phase'), 'canTick' => $canTick, 'manages' => $manages && $open,
            'actionRoutes' => OnboardingTemplateTask::actionRoutes(), 'isSelf' => (int) $onboarding->employee?->user_id === (int) $user->id,
        ];
        if ($data['manages']) {
            $data += $this->ownerOptions($hr, $user);
        }

        return view('onboarding.show', $data);
    }

    public function store(StartOnboardingRequest $request, OnboardingService $service, HrAccess $hr)
    {
        $user = $request->user();
        $employee = Employee::query()->findOrFail($request->integer('employee_id'));
        abort_unless($hr->manages($user, $employee->branch_id ? (int) $employee->branch_id : null, 'start-onboarding'), 403);
        $template = OnboardingTemplate::query()->findOrFail($request->integer('template_id'));
        if ($template->branch_id !== null && (int) $template->branch_id !== (int) $employee->branch_id) {
            throw ValidationException::withMessages(['template_id' => 'Mẫu này không áp dụng cho chi nhánh của nhân viên.']);
        }

        $owners = $request->owners() + $service->defaultOwners($employee, $user);
        $onboarding = $service->start($employee, $template, $owners, \Carbon\Carbon::parse($request->input('start_date')), $user);

        return redirect()->route('onboarding.show', $onboarding)->with('success', "Đã bắt đầu hành trình hội nhập cho {$employee->name}.");
    }

    public function update(UpdateOnboardingRequest $request, Onboarding $onboarding, OnboardingService $service, HrAccess $hr)
    {
        $onboarding->load('employee');
        abort_unless($hr->manages($request->user(), $onboarding->employee?->branch_id ? (int) $onboarding->employee->branch_id : null, 'start-onboarding'), 403);
        $service->updateOwners($onboarding, $request->owners(), $request->user());

        return redirect()->route('onboarding.show', $onboarding)->with('success', 'Đã cập nhật người phụ trách.');
    }

    public function cancel(Request $request, Onboarding $onboarding, OnboardingService $service, HrAccess $hr)
    {
        $request->validate(['reason' => 'required|string|max:500', '_modal' => 'nullable|string|max:100'], [], ['reason' => 'lý do huỷ']);
        $onboarding->load('employee');
        abort_unless($hr->manages($request->user(), $onboarding->employee?->branch_id ? (int) $onboarding->employee->branch_id : null, 'start-onboarding'), 403);
        $service->cancel($onboarding, $request->user(), (string) $request->input('reason'));

        return redirect()->route('onboarding.index')->with('success', 'Đã huỷ hành trình hội nhập.');
    }

    public function print(Request $request, Onboarding $onboarding, HrAccess $hr)
    {
        $onboarding->load(['employee.team:id,name', 'employee.position:id,name', 'employee.branch:id,name', 'hrOwner:id,name', 'manager:id,name', 'itOwner:id,name', 'buddy:id,code,name']);
        $this->authorizeView($request, $onboarding, $hr);

        return view('onboarding.print', ['onboarding' => $onboarding, 'phases' => $onboarding->tasks()->with('assignee:id,name')->get()->groupBy('phase')]);
    }
}
