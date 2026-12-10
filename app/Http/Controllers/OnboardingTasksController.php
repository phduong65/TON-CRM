<?php

namespace App\Http\Controllers;

use App\Http\Requests\OnboardingTaskNoteRequest;
use App\Models\OnboardingTask;
use App\Services\Hr\Onboarding\OnboardingService;
use Illuminate\Http\Request;

class OnboardingTasksController extends Controller
{
    public function complete(OnboardingTaskNoteRequest $request, OnboardingTask $task, OnboardingService $service)
    {
        abort_unless($service->canComplete($request->user(), $task), 403);
        $service->complete($task, $request->user(), $request->filled('note') ? trim((string) $request->input('note')) : null);

        return redirect()->back()->with('success', 'Đã đánh dấu hoàn thành.');
    }

    public function reopen(Request $request, OnboardingTask $task, OnboardingService $service)
    {
        abort_unless($service->canComplete($request->user(), $task), 403);
        $service->reopen($task, $request->user());

        return redirect()->back()->with('success', 'Đã mở lại việc.');
    }

    public function note(OnboardingTaskNoteRequest $request, OnboardingTask $task, OnboardingService $service)
    {
        abort_unless($service->canComplete($request->user(), $task), 403);
        $task->loadMissing('onboarding');
        if ($task->onboarding?->status === 'cancelled') {
            return redirect()->back()->with('error', 'Hành trình hội nhập đã huỷ, không thể sửa ghi chú.');
        }
        $task->update(['note' => $request->filled('note') ? trim((string) $request->input('note')) : null]);
        activity()->performedOn($task)->causedBy($request->user())->inLog('onboarding')
            ->withProperties(['onboarding_id' => $task->onboarding_id, 'title' => $task->title])->log('noted_onboarding_task');

        return redirect()->back()->with('success', 'Đã lưu ghi chú.');
    }
}
