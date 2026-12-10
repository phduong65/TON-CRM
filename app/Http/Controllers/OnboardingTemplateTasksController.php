<?php

namespace App\Http\Controllers;

use App\Http\Requests\OnboardingTemplateTaskRequest;
use App\Models\OnboardingTemplate;
use App\Models\OnboardingTemplateTask;
use App\Services\Hr\HrAccess;
use Illuminate\Http\Request;

class OnboardingTemplateTasksController extends Controller
{
    private function authorizeTemplate(Request $request, OnboardingTemplate $template, HrAccess $hr): void
    {
        abort_unless($hr->manages($request->user(), $template->branch_id ? (int) $template->branch_id : null, 'manage-onboarding-templates'), 403);
    }

    private function back(string $message)
    {
        return redirect()->route('onboarding-templates.index')->with('success', $message);
    }

    public function store(OnboardingTemplateTaskRequest $request, OnboardingTemplate $template, HrAccess $hr)
    {
        $this->authorizeTemplate($request, $template, $hr);
        $payload = $request->payload();
        $payload['sort_order'] ??= ((int) $template->tasks()->max('sort_order')) + 10;
        $task = $template->tasks()->create($payload);
        activity()->performedOn($template)->causedBy($request->user())->withProperties(['task' => $task->title])->log('added_onboarding_template_task');

        return $this->back('Đã thêm việc vào mẫu.');
    }

    public function update(OnboardingTemplateTaskRequest $request, OnboardingTemplateTask $task, HrAccess $hr)
    {
        $template = $task->template;
        $this->authorizeTemplate($request, $template, $hr);
        $payload = $request->payload();
        $payload['sort_order'] ??= $task->sort_order;
        $task->update($payload);
        activity()->performedOn($template)->causedBy($request->user())->withProperties(['task' => $task->title])->log('updated_onboarding_template_task');

        return $this->back('Đã lưu việc trong mẫu.');
    }

    public function destroy(Request $request, OnboardingTemplateTask $task, HrAccess $hr)
    {
        $template = $task->template;
        $this->authorizeTemplate($request, $template, $hr);
        $task->delete();
        activity()->performedOn($template)->causedBy($request->user())->withProperties(['task' => $task->title])->log('deleted_onboarding_template_task');

        return $this->back('Đã xoá việc khỏi mẫu.');
    }
}
