<?php

namespace App\Http\Controllers;

use App\Models\Onboarding;
use App\Models\OnboardingTask;
use Illuminate\Http\Request;

/** Hành trình hội nhập của tôi và các việc hội nhập tôi phụ trách (chỉ tên, mã, phòng ban của người mới). */
class MyOnboardingController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $employeeId = $user->employee?->id;

        $mine = $employeeId
            ? Onboarding::query()->where('employee_id', $employeeId)->whereIn('status', ['active', 'completed'])->latest('id')->first()
            : null;
        $myTasks = $mine ? $mine->tasks()->with('assignee:id,name')->get()->groupBy('phase') : collect();

        $assigned = OnboardingTask::query()
            ->with(['onboarding:id,employee_id,start_date,status', 'onboarding.employee:id,code,name,team_id', 'onboarding.employee.team:id,name'])
            ->where('assignee_user_id', $user->id)->whereNull('done_at')
            ->whereHas('onboarding', fn ($q) => $q->where('status', 'active')->when($mine, fn ($w) => $w->where('id', '!=', $mine->id)))
            ->orderBy('due_date')->orderBy('id')->limit(200)->get();

        return view('my-onboarding.index', compact('mine', 'myTasks', 'assigned'));
    }
}
