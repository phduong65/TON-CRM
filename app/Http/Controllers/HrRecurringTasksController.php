<?php

namespace App\Http\Controllers;

use App\Http\Requests\HrRecurringTaskRequest;
use App\Models\Branch;
use App\Models\HrRecurringTask;
use App\Models\User;
use App\Services\Hr\Inbox\HrInboxService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HrRecurringTasksController extends Controller
{
    public function index(Request $request, HrInboxService $service)
    {
        $user = $request->user();
        $canManage = $user->can('manage-hr-recurring-tasks');

        return view('hr-recurring-tasks.index', [
            'recurring' => $service->recurringUpcoming($user),
            'recurringTasks' => $canManage ? HrRecurringTask::with('branch:id,name')->orderBy('sort_order')->orderBy('id')->get() : collect(),
            'branches' => $user->can('manage-hr-all-branches') ? Branch::orderBy('name')->get(['id', 'name'])
                : Branch::whereKey($user->employee?->branch_id ?: 0)->get(['id', 'name']),
            'owners' => $canManage ? User::orderBy('name')->get(['id', 'name']) : collect(),
            'recurringRoutes' => config('hr-inbox.recurring_routes', []),
        ]);
    }

    public function store(HrRecurringTaskRequest $request)
    {
        $data = $request->payload() + ['created_by' => $request->user()->id];
        DB::transaction(function () use ($data, $request) {
            $task = HrRecurringTask::create($data);
            activity()->performedOn($task)->causedBy($request->user())->inLog('hr_inbox')->withProperties(['name' => $task->name])->log('created_hr_recurring_task');
        });

        return redirect()->route('hr-recurring-tasks.index')->with('success', 'Đã thêm việc định kỳ.');
    }

    public function update(HrRecurringTaskRequest $request, HrRecurringTask $recurringTask)
    {
        $data = $request->payload();
        DB::transaction(function () use ($data, $recurringTask, $request) {
            $task = HrRecurringTask::lockForUpdate()->findOrFail($recurringTask->id);
            $task->update($data);
            activity()->performedOn($task)->causedBy($request->user())->inLog('hr_inbox')->withProperties(['name' => $task->name])->log('updated_hr_recurring_task');
        });

        return redirect()->route('hr-recurring-tasks.index')->with('success', 'Đã cập nhật việc định kỳ.');
    }

    public function destroy(Request $request, HrRecurringTask $recurringTask)
    {
        DB::transaction(function () use ($recurringTask, $request) {
            $task = HrRecurringTask::lockForUpdate()->findOrFail($recurringTask->id);
            $task->delete();
            activity()->performedOn($task)->causedBy($request->user())->inLog('hr_inbox')->withProperties(['name' => $task->name])->log('deleted_hr_recurring_task');
        });

        return redirect()->route('hr-recurring-tasks.index')->with('success', 'Đã xoá việc định kỳ.');
    }
}
