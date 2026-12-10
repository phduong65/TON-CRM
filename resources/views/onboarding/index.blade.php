@extends('layouts.admin')

@section('title', 'Hội nhập nhân sự mới')
@section('page-title', 'Hội nhập nhân sự mới')
@section('page-subtitle', 'Theo dõi hành trình từ trước ngày đi làm đến khi ký hợp đồng chính thức')
@section('breadcrumb', 'Nhân sự / Hội nhập nhân sự mới')

@section('page-actions')
@can('manage-onboarding-templates')
<a class="btn-secondary" href="{{ route('onboarding-templates.index') }}"><i class="bi bi-collection" aria-hidden="true"></i> Kho biểu mẫu</a>
@endcan
@endsection

@section('content')
@php
    $statusBadge = ['active' => 'badge-info', 'completed' => 'badge-success', 'cancelled' => 'badge-neutral'];
    $statusTabs = ['active' => 'Đang hội nhập', 'completed' => 'Đã hoàn tất', 'cancelled' => 'Đã huỷ', 'all' => 'Tất cả'];
    $today = today();
    $query = fn (array $extra) => route('onboarding.index', array_merge(request()->only(['status', 'view', 'search']), $extra));
@endphp

<div class="mb-5 grid grid-cols-2 gap-3 md:grid-cols-4" aria-label="Số liệu hội nhập">
    @foreach([
        ['Người đang hội nhập', $stats['active'], 'bi-person-lines-fill', ''],
        ['Có việc quá hạn', $stats['overdue'], 'bi-alarm', $stats['overdue'] ? 'text-red-600 dark:text-red-400' : ''],
        ['Chuẩn bị hội nhập', $stats['prepare'], 'bi-hourglass-split', $stats['prepare'] ? 'text-amber-600 dark:text-amber-400' : ''],
        ['Đã hoàn tất', $stats['completed'], 'bi-patch-check', ''],
    ] as [$label, $value, $icon, $tone])
    <div class="card p-4"><p class="flex items-center gap-1.5 text-xs text-slate-500"><i class="bi {{ $icon }}" aria-hidden="true"></i>{{ $label }}</p><p class="mt-1 text-xl font-bold tabular-nums {{ $tone }}">{{ number_format($value) }}</p></div>
    @endforeach
</div>

@if($prepare->isNotEmpty())
<section class="card mb-5 overflow-hidden" aria-label="Chuẩn bị hội nhập">
    <div class="border-b border-slate-200 px-5 py-3 dark:border-slate-700"><h2 class="text-sm font-semibold">Chuẩn bị hội nhập</h2><p class="text-xs text-slate-500">Nhân viên mới vào làm trong {{ \App\Http\Controllers\OnboardingController::NEW_HIRE_DAYS }} ngày gần đây (hoặc sắp vào làm) chưa có hành trình.</p></div>
    <ul class="divide-y divide-slate-200 dark:divide-slate-700">
        @foreach($prepare as $e)
        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm">
            <div class="min-w-0"><p class="font-semibold">{{ $e->name }} <span class="font-mono text-xs font-normal text-slate-500">{{ $e->code }}</span></p>
                <p class="text-xs text-slate-500">{{ $e->team?->name }}@if($e->position) · {{ $e->position->name }}@endif · vào làm {{ $e->joined_at?->format('d/m/Y') ?? '—' }}</p></div>
            @can('start-onboarding')
            <button type="button" class="btn-primary" data-employee-id="{{ $e->id }}" data-employee-name="{{ $e->name }} ({{ $e->code }})" data-start="{{ ($e->joined_at ?? today())->toDateString() }}" data-template="{{ $suggested[$e->id] }}" onclick="openStartOnboarding(this)"><i class="bi bi-play-fill" aria-hidden="true"></i> Bắt đầu</button>
            @endcan
        </li>
        @endforeach
    </ul>
</section>
@endif

<form method="GET" action="{{ route('onboarding.index') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
    <input type="hidden" name="view" value="{{ $view }}">
    <div class="min-w-44"><label class="form-label" for="onb-status">Tình trạng</label><select class="form-input" id="onb-status" name="status">@foreach($statusTabs as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach</select></div>
    <div class="min-w-56 flex-1"><label class="form-label" for="onb-search">Tìm nhân viên</label><input class="form-input" id="onb-search" name="search" value="{{ request('search') }}" placeholder="Tên hoặc mã nhân viên..."></div>
    <button class="btn-secondary" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Lọc</button>
    <a class="btn-ghost" href="{{ route('onboarding.index') }}">Xoá lọc</a>
    <div class="ml-auto inline-flex overflow-hidden rounded-lg border border-slate-200 dark:border-slate-700" role="group" aria-label="Chế độ xem">
        <a href="{{ $query(['view' => 'list']) }}" class="px-3 py-2 text-sm {{ $view === 'list' ? 'bg-pcrm-600 text-white' : 'bg-white dark:bg-slate-800' }}" aria-pressed="{{ $view === 'list' ? 'true' : 'false' }}"><i class="bi bi-list-ul" aria-hidden="true"></i> Danh sách</a>
        <a href="{{ $query(['view' => 'card']) }}" class="px-3 py-2 text-sm {{ $view === 'card' ? 'bg-pcrm-600 text-white' : 'bg-white dark:bg-slate-800' }}" aria-pressed="{{ $view === 'card' ? 'true' : 'false' }}"><i class="bi bi-grid" aria-hidden="true"></i> Thẻ</a>
    </div>
</form>

@if($onboardings->isEmpty())
<div class="card"><x-empty-state mascot title="Chưa có hành trình hội nhập nào trong phạm vi được cấp quyền." /></div>
@elseif($view === 'card')
<div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
    @foreach($onboardings as $o)
    @include('onboarding.partials.progress-card', ['o' => $o, 'next' => $openTasks[$o->id] ?? collect()])
    @endforeach
</div>
@else
<div class="card overflow-hidden">
    <div class="overflow-auto">
        <table class="w-full min-w-[960px] text-sm tabular-nums">
            <thead><tr><x-th-sort column="employee" label="Nhân viên" /><x-th-sort column="start_date" label="Thời gian" /><x-th-sort column="hr_owner" label="Người phụ trách" /><x-th-sort column="status" label="Tình trạng" /><x-th-sort column="progress" label="Tiến độ" /><th class="table-th">Việc tiếp theo</th><th class="table-th">Thao tác</th></tr></thead>
            <tbody>
            @foreach($onboardings as $o)
            @php($open = $openTasks[$o->id] ?? collect())
            @php($next = $open->first())
            @php($late = $open->filter(fn ($t) => $t->due_date && $t->due_date->lt($today))->count())
            <tr class="border-b border-slate-200 last:border-0 dark:border-slate-700">
                <td class="px-4 py-3"><a class="font-semibold hover:underline" href="{{ route('onboarding.show', $o) }}">{{ $o->employee?->name }}</a><p class="font-mono text-xs text-slate-500">{{ $o->employee?->code }} · {{ $o->employee?->team?->name }}</p></td>
                <td class="whitespace-nowrap px-4 py-3">Từ {{ $o->start_date->format('d/m/Y') }}<p class="text-xs text-slate-500">{{ $o->template_name }}</p></td>
                <td class="px-4 py-3 text-xs"><p>Nhân sự: {{ $o->hrOwner?->name ?? '—' }}</p><p>Trưởng BP: {{ $o->manager?->name ?? '—' }}</p><p>Thiết bị: {{ $o->itOwner?->name ?? '—' }}</p><p>Đồng hành: {{ $o->buddy?->name ?? '—' }}</p></td>
                <td class="px-4 py-3"><span class="badge {{ $statusBadge[$o->status] ?? 'badge-neutral' }}">{{ $o->statusLabel() }}</span>@if($o->status === 'active' && $late)<p class="mt-1"><span class="badge badge-danger">{{ $late }} việc quá hạn</span></p>@endif</td>
                <td class="min-w-36 px-4 py-3"><div class="h-2 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $o->progressPercent() }}"><div class="h-full rounded-full bg-pcrm-600" style="width: {{ $o->progressPercent() }}%"></div></div><p class="mt-1 text-xs text-slate-500">{{ $o->done_tasks }}/{{ $o->total_tasks }} việc · {{ $o->progressPercent() }}%</p></td>
                <td class="min-w-48 px-4 py-3 text-xs">@if($o->status === 'active' && $next)<p class="font-medium">{{ $next->title }}</p><p class="{{ $next->due_date && $next->due_date->lt($today) ? 'text-red-600 dark:text-red-400' : 'text-slate-500' }}">Hạn {{ $next->due_date?->format('d/m/Y') ?? '—' }}</p>@else<span class="text-slate-400">—</span>@endif</td>
                <td class="px-4 py-3"><a class="btn-secondary whitespace-nowrap" href="{{ route('onboarding.show', $o) }}"><i class="bi bi-list-check" aria-hidden="true"></i> Xem checklist</a></td>
            </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
<div class="mt-4">{{ $onboardings->links() }}</div>
@endsection

@can('start-onboarding')
@push('modals')
@include('onboarding.partials.start-modal')
@endpush
@endcan
@include('hr.partials.modal-script')
@can('start-onboarding')
@push('scripts')
<script>
window.openStartOnboarding = function (button) {
    const form = document.getElementById('start-onboarding-form');
    form.elements.employee_id.value = button.dataset.employeeId;
    document.getElementById('start-onboarding-employee').textContent = button.dataset.employeeName;
    form.elements.start_date.value = button.dataset.start;
    if (button.dataset.template) form.elements.template_id.value = button.dataset.template;
    openModal('start-onboarding');
};
</script>
@endpush
@endcan
