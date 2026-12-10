@extends('layouts.admin')

@section('title', 'Hội nhập · '.$onboarding->employee?->name)
@section('page-title', 'Hội nhập · '.$onboarding->employee?->name)
@section('page-subtitle', $onboarding->template_name.' · từ '.$onboarding->start_date->format('d/m/Y'))
@section('breadcrumb', 'Nhân sự / Hội nhập nhân sự mới / '.$onboarding->employee?->code)

@section('page-actions')
@can('view-onboarding')
<a class="btn-secondary" href="{{ route('onboarding.index') }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Về danh sách</a>
<a class="btn-secondary" target="_blank" rel="noopener" href="{{ route('onboarding.print', $onboarding) }}"><i class="bi bi-printer" aria-hidden="true"></i> In checklist</a>
@else
<a class="btn-secondary" href="{{ route('my-onboarding.index') }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Hành trình của tôi</a>
@endcan
@if($manages)
<button type="button" class="btn-secondary" onclick="openModal('owners-onboarding')"><i class="bi bi-people" aria-hidden="true"></i> Đổi người phụ trách</button>
@if($onboarding->status === 'active')<button type="button" class="btn-ghost text-red-600" onclick="openModal('cancel-onboarding')"><i class="bi bi-x-circle" aria-hidden="true"></i> Huỷ hành trình</button>@endif
@endif
@endsection

@section('content')
@php
    $statusBadge = ['active' => 'badge-info', 'completed' => 'badge-success', 'cancelled' => 'badge-neutral'];
    $today = today();
    $phaseNames = \App\Models\OnboardingTemplateTask::PHASES;
@endphp

@if($errors->has('task') || $errors->has('status'))
<div class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200" role="alert">@foreach(array_merge($errors->get('task'), $errors->get('status')) as $message)<p>{{ $message }}</p>@endforeach</div>
@endif

<section class="card mb-5 p-5" aria-label="Tổng quan hội nhập">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-lg font-bold">{{ $onboarding->employee?->name }} <span class="font-mono text-sm font-normal text-slate-500">{{ $onboarding->employee?->code }}</span></p>
            <p class="text-sm text-slate-500">{{ $onboarding->employee?->position?->name }}@if($onboarding->employee?->position) · @endif{{ $onboarding->employee?->team?->name }} · {{ $onboarding->employee?->branch?->name }}</p>
        </div>
        <span class="badge {{ $statusBadge[$onboarding->status] ?? 'badge-neutral' }}">{{ $onboarding->statusLabel() }}</span>
    </div>
    <div class="mt-4">
        <div class="h-2.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $onboarding->progressPercent() }}"><div class="h-full rounded-full bg-pcrm-600" style="width: {{ $onboarding->progressPercent() }}%"></div></div>
        <p class="mt-1 text-xs text-slate-500">{{ $onboarding->done_tasks }}/{{ $onboarding->total_tasks }} việc đã xong · {{ $onboarding->progressPercent() }}%@if($onboarding->completed_at) · hoàn tất {{ $onboarding->completed_at->format('d/m/Y') }}@endif</p>
    </div>
    <dl class="mt-4 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
        <div><dt class="text-xs text-slate-500">Phụ trách nhân sự</dt><dd class="font-medium">{{ $onboarding->hrOwner?->name ?? '—' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Trưởng bộ phận</dt><dd class="font-medium">{{ $onboarding->manager?->name ?? '—' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Phụ trách thiết bị, tài khoản</dt><dd class="font-medium">{{ $onboarding->itOwner?->name ?? '—' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Người đồng hành</dt><dd class="font-medium">{{ $onboarding->buddy?->name ?? '—' }}</dd></div>
    </dl>
    @if($onboarding->status === 'cancelled')<p class="mt-3 text-sm text-slate-600 dark:text-slate-300">Đã huỷ {{ $onboarding->cancelled_at?->format('d/m/Y') }}: {{ $onboarding->cancel_reason }}</p>@endif
</section>

<div class="space-y-5">
    @foreach($phaseNames as $phaseKey => $phaseLabel)
    @continue(! $phases->has($phaseKey))
    @php $rows = $phases[$phaseKey]; @endphp
    <section class="card overflow-hidden" aria-label="{{ $phaseLabel }}">
        <header class="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-700"><h2 class="text-sm font-semibold">{{ $phaseLabel }}</h2><span class="text-xs text-slate-500">{{ $rows->whereNotNull('done_at')->count() }}/{{ $rows->count() }} xong</span></header>
        <ul class="divide-y divide-slate-200 dark:divide-slate-700">
            @foreach($rows as $t)
            @php
                $done = $t->done_at !== null;
                $late = ! $done && $t->due_date && $t->due_date->lt($today);
                $route = $t->action_route && isset($actionRoutes[$t->action_route]) && auth()->user()->can($actionRoutes[$t->action_route]['permission']) ? $actionRoutes[$t->action_route] : null;
                $tick = $canTick[$t->id] ?? false;
            @endphp
            <li class="flex flex-wrap items-start gap-3 px-5 py-3 text-sm">
                <div class="pt-0.5">
                    @if($tick)
                    <form method="POST" action="{{ route($done ? 'onboarding-tasks.reopen' : 'onboarding-tasks.complete', $t) }}">@csrf
                        <button type="submit" class="flex h-6 w-6 items-center justify-center rounded border {{ $done ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-slate-400 bg-white dark:bg-slate-800' }}" aria-label="{{ $done ? 'Mở lại: ' : 'Đánh dấu xong: ' }}{{ $t->title }}">@if($done)<i class="bi bi-check-lg" aria-hidden="true"></i>@endif</button>
                    </form>
                    @else
                    <span class="flex h-6 w-6 items-center justify-center rounded border {{ $done ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-slate-300 dark:border-slate-600' }}" role="img" aria-label="{{ $done ? 'Đã xong' : 'Chưa xong' }}">@if($done)<i class="bi bi-check-lg" aria-hidden="true"></i>@endif</span>
                    @endif
                </div>
                <div class="min-w-0 flex-1">
                    <p class="font-medium {{ $done ? 'text-slate-500 line-through' : '' }}">{{ $t->title }}@unless($t->is_required) <span class="badge badge-neutral">Không bắt buộc</span>@endunless</p>
                    @if($t->description)<p class="mt-0.5 text-xs text-slate-500">{{ $t->description }}</p>@endif
                    <p class="mt-1 text-xs text-slate-500">{{ $t->assigneeLabel() }}@if($t->assignee) · {{ $t->assignee->name }}@endif
                        · hạn <span class="{{ $late ? 'font-semibold text-red-600 dark:text-red-400' : '' }}">{{ $t->due_date?->format('d/m/Y') ?? '—' }}</span>@if($late) <span class="badge badge-danger">Quá hạn</span>@endif
                        @if($done) · xong {{ $t->done_at->format('d/m/Y H:i') }}@if($t->doneBy) bởi {{ $t->doneBy->name }}@endif @endif</p>
                    @if($t->note)<p class="mt-1 rounded bg-slate-50 px-2 py-1 text-xs dark:bg-slate-700/40">Ghi chú: {{ $t->note }}</p>@endif
                    @if($tick)
                    <details class="mt-1"><summary class="cursor-pointer text-xs text-pcrm-600 dark:text-pcrm-300">Ghi chú</summary>
                        <form method="POST" action="{{ route('onboarding-tasks.note', $t) }}" class="mt-1 flex gap-2">@csrf @method('PUT')<input class="form-input" name="note" maxlength="1000" value="{{ $t->note }}" aria-label="Ghi chú cho {{ $t->title }}"><button class="btn-secondary" type="submit">Lưu</button></form>
                    </details>
                    @endif
                </div>
                @if($route && ! $done)<a class="btn-secondary whitespace-nowrap" href="{{ route($t->action_route) }}"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> {{ $route['label'] }}</a>@endif
            </li>
            @endforeach
        </ul>
    </section>
    @endforeach
</div>
@endsection

@if($manages)
@push('modals')
@include('onboarding.partials.owners-modal')
@if($onboarding->status === 'active')@include('onboarding.partials.cancel-modal')@endif
@endpush
@endif
@include('hr.partials.modal-script')
