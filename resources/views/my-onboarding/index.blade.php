@extends('layouts.admin')

@section('title', 'Hành trình hội nhập của tôi')
@section('page-title', 'Hành trình hội nhập của tôi')
@section('page-subtitle', 'Các việc cần làm khi bắt đầu công việc mới và việc hội nhập bạn được giao hỗ trợ')
@section('breadcrumb', 'Nhân sự / Hành trình hội nhập của tôi')

@section('content')
@php($today = today())
@if($errors->has('task'))
<div class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200" role="alert">@foreach($errors->get('task') as $message)<p>{{ $message }}</p>@endforeach</div>
@endif

<section class="card mb-5 overflow-hidden" aria-label="Hành trình của tôi">
    <header class="border-b border-slate-200 px-5 py-3 dark:border-slate-700"><h2 class="text-sm font-semibold">Hành trình của tôi</h2></header>
    @if($mine)
    <div class="p-5">
        <x-mascot :pose="$mine->progressPercent() >= 100 ? 'celebrate' : 'thinking'" class="float-right ml-3 h-20 w-20" />
        <p class="text-sm text-slate-500">{{ $mine->template_name }} · từ {{ $mine->start_date->format('d/m/Y') }} · {{ $mine->statusLabel() }}</p>
        <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $mine->progressPercent() }}"><div class="h-full rounded-full bg-pcrm-600" style="width: {{ $mine->progressPercent() }}%"></div></div>
        <p class="mt-1 text-xs text-slate-500">{{ $mine->done_tasks }}/{{ $mine->total_tasks }} việc · {{ $mine->progressPercent() }}%</p>
        <p class="mt-3"><a class="btn-secondary" href="{{ route('onboarding.show', $mine) }}"><i class="bi bi-list-check" aria-hidden="true"></i> Xem toàn bộ checklist</a></p>
        @php($mineOpen = $myTasks->flatten()->filter(fn ($t) => $t->assignee_user_id === auth()->id() && ! $t->done_at))
        @if($mineOpen->isNotEmpty())
        <h3 class="mt-4 text-sm font-semibold">Việc bạn cần tự làm</h3>
        <ul class="mt-2 divide-y divide-slate-200 dark:divide-slate-700">
            @foreach($mineOpen as $t)
            <li class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                <span>{{ $t->title }} <span class="text-xs {{ $t->due_date && $t->due_date->lt($today) ? 'font-semibold text-red-600 dark:text-red-400' : 'text-slate-500' }}">· hạn {{ $t->due_date?->format('d/m/Y') ?? '—' }}</span></span>
                <form method="POST" action="{{ route('onboarding-tasks.complete', $t) }}">@csrf<button class="btn-secondary" type="submit"><i class="bi bi-check2" aria-hidden="true"></i> Đã xong</button></form>
            </li>
            @endforeach
        </ul>
        @endif
    </div>
    @else
    <x-empty-state mascot title="Bạn chưa có hành trình hội nhập." />
    @endif
</section>

<section class="card overflow-hidden" aria-label="Việc hội nhập tôi phụ trách">
    <header class="border-b border-slate-200 px-5 py-3 dark:border-slate-700"><h2 class="text-sm font-semibold">Việc hội nhập tôi phụ trách</h2><p class="text-xs text-slate-500">Chỉ hiện tên, mã và phòng ban của người mới.</p></header>
    <ul class="divide-y divide-slate-200 dark:divide-slate-700">
        @forelse($assigned as $t)
        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm">
            <div class="min-w-0"><p class="font-medium">{{ $t->title }}</p>
                <p class="text-xs text-slate-500">{{ $t->onboarding?->employee?->name }} <span class="font-mono">{{ $t->onboarding?->employee?->code }}</span> · {{ $t->onboarding?->employee?->team?->name }} · <span class="{{ $t->due_date && $t->due_date->lt($today) ? 'font-semibold text-red-600 dark:text-red-400' : '' }}">hạn {{ $t->due_date?->format('d/m/Y') ?? '—' }}</span></p></div>
            <form method="POST" action="{{ route('onboarding-tasks.complete', $t) }}">@csrf<button class="btn-secondary" type="submit"><i class="bi bi-check2" aria-hidden="true"></i> Đã xong</button></form>
        </li>
        @empty
        <li class="p-6 text-center text-sm text-slate-500">Bạn không có việc hội nhập nào đang chờ.</li>
        @endforelse
    </ul>
</section>
@endsection
