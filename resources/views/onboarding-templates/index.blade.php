@extends('layouts.admin')

@section('title', 'Thiết lập hành trình hội nhập')
@section('page-title', 'Thiết lập hành trình')
@section('page-subtitle', 'Kho biểu mẫu hội nhập: mỗi mẫu là một checklist theo giai đoạn, chụp lại khi bắt đầu cho từng người mới')
@section('breadcrumb', 'Nhân sự / Hội nhập nhân sự mới / Kho biểu mẫu')

@section('page-actions')
<a class="btn-secondary" href="{{ route('onboarding.index') }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Về Hội nhập</a>
<button type="button" class="btn-primary" onclick="openModal('create-onboarding-template')"><i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm mẫu</button>
@endsection

@section('content')
@php
    $phases = \App\Models\OnboardingTemplateTask::PHASES;
    $roles = \App\Models\OnboardingTemplateTask::ASSIGNEE_ROLES;
    $anchors = \App\Models\OnboardingTemplateTask::DUE_ANCHORS;
    $types = \App\Http\Requests\OnboardingTemplateRequest::EMPLOYMENT_TYPES;
@endphp
<p class="mb-4 text-sm text-slate-500">Sửa hoặc xoá mẫu không ảnh hưởng người đang hội nhập: họ giữ nguyên bản checklist đã chụp khi bắt đầu.</p>

<div class="space-y-4">
@forelse($templates as $template)
<article class="card overflow-hidden">
    <header class="flex flex-wrap items-start justify-between gap-3 p-5">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2"><h2 class="text-base font-semibold">{{ $template->name }}</h2><span class="font-mono text-xs text-slate-500">{{ $template->code }}</span>
                <span class="badge {{ $template->is_active ? 'badge-success' : 'badge-neutral' }}">{{ $template->is_active ? 'Đang bật' : 'Đang tắt' }}</span>
                @if($template->auto_start)<span class="badge badge-info">Tự chạy khi tạo nhân viên</span>@endif</div>
            @php($scope = $template->scope ?? [])
            <p class="mt-1 text-xs text-slate-500">{{ $template->branch?->name ?? 'Mọi chi nhánh' }} ·
                {{ ! empty($scope['position_ids']) ? count($scope['position_ids']).' chức danh' : 'mọi chức danh' }} ·
                {{ ! empty($scope['team_ids']) ? count($scope['team_ids']).' phòng ban' : 'mọi phòng ban' }} ·
                {{ ! empty($scope['employment_types']) ? collect($scope['employment_types'])->map(fn ($k) => $types[$k] ?? $k)->implode(', ') : 'mọi loại lao động' }}
                · {{ $template->tasks->count() }} việc · {{ $template->onboardings_count }} người đã dùng</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="btn-secondary" onclick="openModal('edit-template-{{ $template->id }}')">Sửa</button>
            <form method="POST" action="{{ route('onboarding-templates.toggle', $template) }}">@csrf<button class="btn-secondary" type="submit">{{ $template->is_active ? 'Tắt' : 'Bật' }}</button></form>
            <form method="POST" action="{{ route('onboarding-templates.duplicate', $template) }}">@csrf<button class="btn-secondary" type="submit">Sao chép</button></form>
            <button type="button" class="btn-ghost text-red-600" aria-label="Xoá mẫu {{ $template->name }}" onclick="openModal('delete-template-{{ $template->id }}')"><i class="bi bi-trash" aria-hidden="true"></i></button>
        </div>
    </header>
    <details class="border-t border-slate-200 dark:border-slate-700">
        <summary class="cursor-pointer select-none px-5 py-3 text-sm font-medium">Các việc trong mẫu ({{ $template->tasks->count() }})</summary>
        <div class="px-5 pb-5">
            <div class="mb-3"><button type="button" class="btn-primary" data-action="{{ route('onboarding-template-tasks.store', $template) }}" data-ref="{{ $template->id }}" data-name="{{ $template->name }}" onclick="openTaskCreate(this)"><i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm việc</button></div>
            @foreach($phases as $phaseKey => $phaseLabel)
            @php($rows = $template->tasks->where('phase', $phaseKey))
            @continue($rows->isEmpty())
            <h3 class="mt-3 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $phaseLabel }}</h3>
            <div class="mt-1 overflow-auto">
                <table class="w-full min-w-[720px] text-sm">
                    <tbody>
                    @foreach($rows as $task)
                    @php($data = ['phase' => $task->phase, 'title' => $task->title, 'description' => $task->description, 'assignee_role' => $task->assignee_role, 'due_anchor' => $task->due_anchor,
                        'due_offset_days' => $task->due_offset_days, 'is_required' => $task->is_required, 'action_route' => $task->action_route, 'sort_order' => $task->sort_order])
                    <tr class="border-b border-slate-200 last:border-0 dark:border-slate-700">
                        <td class="py-2 pr-3"><p class="font-medium">{{ $task->title }}@unless($task->is_required) <span class="badge badge-neutral">Không bắt buộc</span>@endunless</p>@if($task->description)<p class="text-xs text-slate-500">{{ $task->description }}</p>@endif</td>
                        <td class="whitespace-nowrap px-3 py-2 text-xs">{{ $roles[$task->assignee_role] ?? $task->assignee_role }}</td>
                        <td class="whitespace-nowrap px-3 py-2 text-xs">{{ $anchors[$task->due_anchor] ?? $task->due_anchor }} {{ $task->due_offset_days >= 0 ? '+' : '−' }}{{ abs($task->due_offset_days) }} ngày</td>
                        <td class="whitespace-nowrap py-2 pl-3 text-right">
                            <button type="button" class="btn-secondary" data-action="{{ route('onboarding-template-tasks.update', $task) }}" data-ref="{{ $task->id }}" data-task="{{ json_encode($data) }}" onclick="openTaskEdit(this)">Sửa</button>
                            <button type="button" class="btn-ghost text-red-600" data-action="{{ route('onboarding-template-tasks.destroy', $task) }}" data-name="{{ $task->title }}" aria-label="Xoá việc {{ $task->title }}" onclick="openTaskDelete(this)"><i class="bi bi-trash" aria-hidden="true"></i></button>
                        </td>
                    </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @endforeach
            @if($template->tasks->isEmpty())<p class="py-4 text-center text-sm text-slate-500">Mẫu chưa có việc nào.</p>@endif
        </div>
    </details>
</article>
@empty
<div class="card p-10 text-center text-slate-500">Chưa có mẫu hành trình nào.</div>
@endforelse
</div>
@endsection

@push('modals')
@include('onboarding-templates.partials.template-modal', ['template' => null, 'modalId' => 'create-onboarding-template', 'modalTitle' => 'Thêm mẫu hành trình'])
@foreach($templates as $template)
@include('onboarding-templates.partials.template-modal', ['modalId' => 'edit-template-'.$template->id, 'modalTitle' => 'Sửa mẫu · '.$template->name])
@include('onboarding-templates.partials.template-delete-modal')
@endforeach
@include('onboarding-templates.partials.task-modal', ['modalId' => 'task-create', 'modalTitle' => 'Thêm việc vào mẫu'])
@include('onboarding-templates.partials.task-modal', ['modalId' => 'task-edit', 'modalTitle' => 'Sửa việc trong mẫu', 'edit' => true])
@include('onboarding-templates.partials.task-delete-modal')
@endpush
@include('hr.partials.modal-script')
@push('scripts')
<script>
(function () {
    const fields = ['phase', 'title', 'description', 'assignee_role', 'due_anchor', 'due_offset_days', 'action_route', 'sort_order'];
    function fill(form, data) {
        fields.forEach(function (name) { if (form.elements[name]) form.elements[name].value = data[name] === null || data[name] === undefined ? '' : data[name]; });
        form.elements.is_required.checked = !!data.is_required;
    }
    window.openTaskCreate = function (button) {
        const form = document.getElementById('task-create-form');
        form.action = button.dataset.action;
        document.getElementById('task-create-ref').value = button.dataset.ref;
        document.getElementById('task-create-template').textContent = button.dataset.name;
        openModal('task-create');
    };
    window.openTaskEdit = function (button) {
        const form = document.getElementById('task-edit-form');
        form.action = button.dataset.action;
        document.getElementById('task-edit-ref').value = button.dataset.ref;
        fill(form, JSON.parse(button.dataset.task));
        openModal('task-edit');
    };
    window.openTaskDelete = function (button) {
        document.getElementById('task-delete-form').action = button.dataset.action;
        document.getElementById('task-delete-name').textContent = button.dataset.name;
        openModal('task-delete');
    };
})();
</script>
@endpush
