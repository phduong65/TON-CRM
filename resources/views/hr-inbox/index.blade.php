@extends('layouts.admin')

@section('title', 'Việc cần xử lý')
@section('page-title', 'Việc cần xử lý')
@section('breadcrumb', 'Nhân sự')

@section('page-subtitle')
    Cảnh báo tự động về hợp đồng, nghỉ phép, chấm công và hồ sơ nhân sự
    @include('hr.partials.modal-script')
@endsection

@section('page-actions')
    @can('manage-hr-alert-settings')
    <button type="button" onclick="openModal('alertRulesModal')" class="btn-secondary"><i class="bi bi-sliders" aria-hidden="true"></i><span>Cấu hình cảnh báo</span></button>
    @endcan
    @can('export-hr-inbox')
    <a href="{{ route('hr-inbox.export', request()->query()) }}" class="btn-secondary"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i><span>Xuất Excel</span></a>
    @endcan
    @include('hr.partials.modal-script')
@endsection

@section('content')
    @php
        $dueTabs = ['overdue' => 'Quá hạn', '7' => '7 ngày', '14' => '14 ngày', '30' => '30 ngày', 'later' => 'Sau 30 ngày', 'all' => 'Tất cả'];
        $statusLabels = ['open' => 'Chưa xử lý', 'resolved' => 'Đã xử lý', 'all' => 'Tất cả'];
        $tabQuery = fn (string $due) => array_merge(request()->except('page'), ['due' => $due]);
    @endphp

    @include('hr-inbox.partials.summary-cards', ['summary' => $summary])

    <details class="card group mb-4">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 rounded-xl px-4 py-3 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-pcrm-500 sm:px-5 [&::-webkit-details-marker]:hidden">
            <span class="flex min-w-0 items-center gap-3"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-pcrm-50 text-pcrm-700 dark:bg-pcrm-950/40 dark:text-pcrm-300"><i class="bi bi-funnel" aria-hidden="true"></i></span><span class="min-w-0"><span class="block text-sm font-semibold text-slate-900 dark:text-white">Bộ lọc công việc</span><span class="block text-xs text-slate-500 dark:text-slate-400">{{ $dueTabs[$filters['due']] }} · {{ $statusLabels[$filters['status']] }}@if($filters['search']) · Tìm: {{ $filters['search'] }}@endif</span></span></span>
            <span class="flex shrink-0 items-center gap-2 text-xs font-semibold text-pcrm-700 dark:text-pcrm-300"><span class="group-open:hidden">Mở bộ lọc</span><span class="hidden group-open:inline">Thu gọn</span><i class="bi bi-chevron-down transition-transform group-open:rotate-180" aria-hidden="true"></i></span>
        </summary>
        <div class="flex flex-col gap-4 border-t border-slate-100 px-4 py-4 dark:border-slate-800 sm:px-5">
            <div class="flex flex-wrap gap-1.5" role="tablist" aria-label="Lọc theo hạn">
                @foreach($dueTabs as $key => $label)
                    <a href="{{ route('hr-inbox.index', $tabQuery($key)) }}" role="tab" aria-selected="{{ $filters['due'] === $key ? 'true' : 'false' }}"
                       class="inline-flex items-center px-3 h-9 rounded-lg text-sm font-medium border transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-pcrm-500 {{ $filters['due'] === $key ? 'bg-pcrm-600 text-white border-pcrm-600' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700' }}">{{ $label }}</a>
                @endforeach
            </div>
            <form method="GET" action="{{ route('hr-inbox.index') }}" class="flex flex-wrap items-end gap-2">
                <input type="hidden" name="due" value="{{ $filters['due'] }}">
                <div><label for="inboxCategory" class="block text-xs font-medium text-slate-500 mb-1">Nhóm</label>
                    <select id="inboxCategory" name="category" class="form-input h-9 text-sm" onchange="this.form.submit()"><option value="">Tất cả</option>@foreach($categories as $k => $l)<option value="{{ $k }}" @selected($filters['category'] === $k)>{{ $l }}</option>@endforeach</select></div>
                <div><label for="inboxType" class="block text-xs font-medium text-slate-500 mb-1">Loại</label>
                    <select id="inboxType" name="type" class="form-input h-9 text-sm" onchange="this.form.submit()"><option value="">Tất cả</option>@foreach($providers as $type => $p)<option value="{{ $type }}" @selected($filters['type'] === $type)>{{ $p->label() }}</option>@endforeach</select></div>
                <div><label for="inboxTeam" class="block text-xs font-medium text-slate-500 mb-1">Phòng ban</label>
                    <select id="inboxTeam" name="team_id" class="form-input h-9 text-sm" onchange="this.form.submit()"><option value="">Tất cả</option>@foreach($teamOptions as $tm)<option value="{{ $tm->id }}" @selected($filters['team_id'] === $tm->id)>{{ $tm->name }}</option>@endforeach</select></div>
                <div><label for="inboxStatus" class="block text-xs font-medium text-slate-500 mb-1">Trạng thái</label>
                    <select id="inboxStatus" name="status" class="form-input h-9 text-sm" onchange="this.form.submit()">@foreach($statusLabels as $k => $l)<option value="{{ $k }}" @selected($filters['status'] === $k)>{{ $l }}</option>@endforeach</select></div>
                <div><label for="inboxSort" class="block text-xs font-medium text-slate-500 mb-1">Sắp xếp</label>
                    <select id="inboxSort" name="sort" class="form-input h-9 text-sm" onchange="this.form.submit()"><option value="severity" @selected($filters['sort'] === 'severity')>Mức độ</option><option value="due" @selected($filters['sort'] === 'due')>Hạn gần nhất</option><option value="employee" @selected($filters['sort'] === 'employee')>Nhân viên</option></select></div>
                <div><label for="inboxSearch" class="block text-xs font-medium text-slate-500 mb-1">Tìm kiếm</label>
                    <input id="inboxSearch" name="search" value="{{ $filters['search'] }}" maxlength="100" placeholder="Tên, mã NV hoặc nội dung" class="form-input h-9 text-sm"></div>
                <button class="btn-secondary h-9" type="submit">Lọc</button>
            </form>
        </div>
    </details>

    <section aria-label="Danh sách việc cần xử lý" class="space-y-3">
        <div class="flex flex-wrap items-baseline justify-between gap-2 px-1"><div><h2 class="text-lg font-semibold text-slate-900 dark:text-white">Danh sách công việc</h2><p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{{ $tasks->total() }} công việc phù hợp bộ lọc</p></div></div>
        @forelse($tasks as $item)
            @include('hr-inbox.partials.task-card', ['task' => $item['task'], 'resolution' => $item['resolution']])
        @empty
            <div class="card px-4 py-10 text-center text-sm text-slate-500"><i class="bi bi-check2-circle text-3xl text-emerald-500 block mb-2" aria-hidden="true"></i>Không có việc nào phù hợp bộ lọc.</div>
        @endforelse
    </section>
    <div class="mt-4">{{ $tasks->links() }}</div>

    @can('resolve-hr-inbox')
        @include('hr-inbox.partials.resolve-modal')
    @endcan
    @can('manage-hr-alert-settings')
        @include('hr-inbox.partials.alert-rules-modal')
    @endcan
    @include('hr.partials.modal-script')
@endsection

