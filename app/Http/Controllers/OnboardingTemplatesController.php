<?php

namespace App\Http\Controllers;

use App\Http\Requests\OnboardingTemplateRequest;
use App\Models\Branch;
use App\Models\OnboardingTemplate;
use App\Models\Position;
use App\Models\Team;
use App\Services\Hr\HrAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OnboardingTemplatesController extends Controller
{
    private function back(string $message)
    {
        return redirect()->route('onboarding-templates.index')->with('success', $message);
    }

    private function branchOf(?int $branchId): ?int
    {
        return $branchId ? (int) $branchId : null;
    }

    public function index(Request $request, HrAccess $hr)
    {
        $user = $request->user();
        $ownBranch = $user->can('manage-hr-all-branches') ? null : (int) ($user->employee?->branch_id ?? 0);
        $templates = OnboardingTemplate::query()->with(['branch:id,name', 'tasks'])->withCount('onboardings')
            ->when($ownBranch !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $ownBranch)))
            ->orderBy('sort_order')->orderBy('id')->get();

        return view('onboarding-templates.index', [
            'templates' => $templates,
            'branches' => $ownBranch === null ? Branch::orderBy('name')->get(['id', 'name']) : Branch::whereKey($ownBranch)->get(['id', 'name']),
            'teams' => Team::orderBy('name')->get(['id', 'name', 'branch_id']),
            'positions' => Position::orderBy('name')->get(['id', 'name']),
            'actionRoutes' => \App\Models\OnboardingTemplateTask::actionRoutes(),
        ]);
    }

    public function store(OnboardingTemplateRequest $request, HrAccess $hr)
    {
        $payload = $request->payload();
        abort_unless($hr->manages($request->user(), $this->branchOf($payload['branch_id']), 'manage-onboarding-templates'), 403);
        $template = OnboardingTemplate::create($payload + ['created_by' => $request->user()->id]);
        activity()->performedOn($template)->causedBy($request->user())->withProperties(['code' => $template->code])->log('created_onboarding_template');

        return $this->back('Đã tạo mẫu hành trình. Hãy thêm các việc cần làm.');
    }

    public function update(OnboardingTemplateRequest $request, OnboardingTemplate $template, HrAccess $hr)
    {
        $payload = $request->payload();
        DB::transaction(function () use ($request, $template, $payload, $hr) {
            $record = OnboardingTemplate::query()->lockForUpdate()->findOrFail($template->id);
            $user = $request->user();
            abort_unless($hr->manages($user, $this->branchOf($record->branch_id), 'manage-onboarding-templates')
                && $hr->manages($user, $this->branchOf($payload['branch_id']), 'manage-onboarding-templates'), 403);
            $record->update($payload);
            activity()->performedOn($record)->causedBy($user)->withProperties(['code' => $record->code, 'changed' => array_keys($record->getChanges())])->log('updated_onboarding_template');
        });

        return $this->back('Đã lưu mẫu hành trình. Người đang hội nhập không bị ảnh hưởng.');
    }

    public function destroy(Request $request, OnboardingTemplate $template, HrAccess $hr)
    {
        abort_unless($hr->manages($request->user(), $this->branchOf($template->branch_id), 'manage-onboarding-templates'), 403);
        $template->delete();
        activity()->performedOn($template)->causedBy($request->user())->withProperties(['code' => $template->code])->log('deleted_onboarding_template');

        return $this->back('Đã xoá mẫu hành trình. Người đang hội nhập vẫn giữ nguyên checklist của họ.');
    }

    public function toggle(Request $request, OnboardingTemplate $template, HrAccess $hr)
    {
        abort_unless($hr->manages($request->user(), $this->branchOf($template->branch_id), 'manage-onboarding-templates'), 403);
        $template->update(['is_active' => ! $template->is_active]);
        activity()->performedOn($template)->causedBy($request->user())->withProperties(['code' => $template->code, 'is_active' => $template->is_active])->log('toggled_onboarding_template');

        return $this->back($template->is_active ? 'Đã bật mẫu.' : 'Đã tắt mẫu.');
    }

    public function duplicate(Request $request, OnboardingTemplate $template, HrAccess $hr)
    {
        abort_unless($hr->manages($request->user(), $this->branchOf($template->branch_id), 'manage-onboarding-templates'), 403);
        $copy = DB::transaction(function () use ($template, $request) {
            $base = mb_substr($template->code, 0, 40).'-COPY';
            $code = $base;
            for ($i = 2; OnboardingTemplate::withTrashed()->where('code', $code)->exists(); $i++) {
                $code = $base.$i;
            }
            $copy = OnboardingTemplate::create(['code' => $code, 'name' => mb_substr($template->name, 0, 140).' (bản sao)', 'branch_id' => $template->branch_id,
                'scope' => $template->scope, 'is_active' => false, 'auto_start' => false, 'sort_order' => $template->sort_order + 1, 'created_by' => $request->user()->id]);
            foreach ($template->tasks as $task) {
                $copy->tasks()->create($task->only(['phase', 'title', 'description', 'assignee_role', 'due_anchor', 'due_offset_days', 'is_required', 'action_route', 'sort_order']));
            }

            return $copy;
        });
        activity()->performedOn($copy)->causedBy($request->user())->withProperties(['from' => $template->code, 'code' => $copy->code])->log('duplicated_onboarding_template');

        return $this->back("Đã sao chép thành mẫu {$copy->code} (đang tắt).");
    }
}
