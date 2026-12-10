<?php

namespace App\Http\Controllers;

use App\Exports\HrInboxExport;
use App\Http\Requests\ResolveHrTaskRequest;
use App\Models\HrTaskResolution;
use App\Models\Team;
use App\Models\User;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Inbox\HrInboxService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class HrInboxController extends Controller
{
    private const PER_PAGE = 25;

    private function filters(Request $request): array
    {
        return [
            'due' => in_array($request->query('due'), ['overdue', '7', '14', '30', 'later', 'all'], true) ? $request->query('due') : 'all',
            'category' => $request->query('category') ?: null,
            'type' => $request->query('type') ?: null,
            'team_id' => $request->filled('team_id') ? $request->integer('team_id') : null,
            'status' => in_array($request->query('status'), ['open', 'resolved', 'all'], true) ? $request->query('status') : 'open',
            'search' => mb_substr(trim((string) $request->query('search', '')), 0, 100),
            'sort' => in_array($request->query('sort'), ['severity', 'employee', 'due'], true) ? $request->query('sort') : 'severity',
        ];
    }

    public function index(Request $request, HrInboxService $service)
    {
        $user = $request->user();
        $filters = $this->filters($request);

        $all = $service->tasks($user, $filters);
        $items = $filters['type'] === 'recurring' ? $all : $all->reject(fn ($i) => $i['task']->type === 'recurring')->values();

        $page = max(1, $request->integer('page', 1));
        $paginator = new LengthAwarePaginator($items->forPage($page, self::PER_PAGE)->values(), $items->count(), self::PER_PAGE, $page, ['path' => $request->url(), 'query' => $request->query()]);

        $employeeIds = $paginator->getCollection()->map(fn ($item) => $item['task']->employeeId)->filter()->unique()->values();
        $taskEmployees = app(HrAccess::class)->employees($user)
            ->whereKey($employeeIds)
            ->with('user:id,avatar')
            ->get(['id', 'user_id', 'name'])
            ->keyBy('id');

        $providers = $service->providers();
        $effective = collect($providers)->map(fn ($p) => $service->effective($p));

        $branchIds = $user->can('manage-hr-all-branches') ? null : [(int) $user->employee?->branch_id];
        $teamOptions = Team::query()->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))->orderBy('name')->get(['id', 'name']);

        return view('hr-inbox.index', [
            'summary' => $service->summary($user),
            'tasks' => $paginator,
            'taskEmployees' => $taskEmployees,
            'filters' => $filters,
            'providers' => $providers,
            'effective' => $effective,
            'categories' => config('hr-inbox.categories'),
            'teamOptions' => $teamOptions,
        ]);
    }

    public function export(Request $request, HrInboxService $service)
    {
        $items = $service->tasks($request->user(), $this->filters($request));

        return Excel::download(new HrInboxExport($items), 'viec-can-xu-ly-'.now()->format('Ymd').'.xlsx');
    }

    public function resolve(ResolveHrTaskRequest $request, HrInboxService $service)
    {
        $user = $request->user();
        $task = $service->find($user, $request->validated('task_key'));
        abort_unless($task, 404);

        DB::transaction(function () use ($task, $user, $request) {
            $resolution = HrTaskResolution::createOrFirst(['task_key' => $task->key], [
                'task_type' => $task->type,
                'employee_id' => $task->employeeId,
                'branch_id' => $task->branchId,
                'due_date' => $task->dueDate?->toDateString(),
                'resolved_by' => $user->id,
                'resolved_at' => now(),
                'note' => $request->validated('note'),
            ]);
            if ($resolution->wasRecentlyCreated) {
                activity()->causedBy($user)->performedOn($resolution)->inLog('hr_inbox')
                    ->withProperties(['task_key' => $task->key, 'task_type' => $task->type, 'note' => $resolution->note])
                    ->log('resolved_hr_task');
            }
        });

        return back()->with('success', 'Đã đánh dấu xử lý xong.');
    }

    public function unresolve(Request $request, HrTaskResolution $resolution, HrAccess $access)
    {
        $user = $request->user();
        $this->authorizeScope($user, $resolution, $access);

        DB::transaction(function () use ($resolution, $user) {
            $locked = HrTaskResolution::lockForUpdate()->find($resolution->id);
            if (! $locked) {
                return;
            }
            $locked->delete();
            activity()->causedBy($user)->inLog('hr_inbox')
                ->withProperties(['task_key' => $locked->task_key, 'task_type' => $locked->task_type])->log('unresolved_hr_task');
        });

        return back()->with('success', 'Đã hoàn tác trạng thái xử lý.');
    }

    private function authorizeScope(User $user, HrTaskResolution $resolution, HrAccess $access): void
    {
        if ($user->can('manage-hr-all-branches')) {
            return;
        }
        $inScope = true;
        if ($resolution->employee_id) {
            $inScope = $access->employees($user)->whereKey($resolution->employee_id)->exists();
        } elseif ($resolution->branch_id) {
            $inScope = (int) $user->employee?->branch_id === (int) $resolution->branch_id;
        }
        abort_unless($inScope, 404);
    }
}
