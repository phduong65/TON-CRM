@extends('layouts.admin')

@section('title', 'Việc định kỳ')
@section('page-title', 'Việc định kỳ')
@section('breadcrumb', 'Nhân sự')
@section('page-subtitle', 'Theo dõi và quản lý các công việc lặp lại hằng tháng')

@section('content')
    @php
        $today = \Carbon\CarbonImmutable::today();
        $overdueCount = collect($recurring)->filter(fn ($task) => ($days = $task->daysLeft($today)) !== null && $days < 0)->count();
        $todayCount = collect($recurring)->filter(fn ($task) => $task->daysLeft($today) === 0)->count();
        $upcomingCount = collect($recurring)->filter(fn ($task) => ($days = $task->daysLeft($today)) !== null && $days > 0)->count();
    @endphp

    <div class="space-y-5">
        <section class="overflow-hidden rounded-2xl border border-blue-100 bg-white dark:border-slate-700 dark:bg-slate-900" aria-label="Tổng quan công việc định kỳ">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 px-5 py-5 dark:border-slate-700 sm:px-6">
                <div class="flex items-center gap-3">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-blue-50 text-xl text-pcrm-700 dark:bg-blue-950 dark:text-blue-200"><i class="bi bi-calendar2-week" aria-hidden="true"></i></span>
                    <div><p class="text-xs font-semibold uppercase tracking-wider text-pcrm-600 dark:text-blue-300">Nhịp công việc HR</p><h2 class="mt-1 text-lg font-bold text-slate-900 dark:text-white">Kế hoạch định kỳ</h2><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Các đầu việc lặp lại cần theo dõi trong từng kỳ.</p></div>
                </div>
                @can('manage-hr-recurring-tasks')
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" class="btn-secondary" aria-controls="recurringManage" aria-expanded="false" onclick="const panel = document.getElementById('recurringManage'); panel.classList.toggle('hidden'); this.setAttribute('aria-expanded', String(!panel.classList.contains('hidden'))); if (!panel.classList.contains('hidden')) panel.scrollIntoView({behavior: 'smooth', block: 'start'});"><i class="bi bi-sliders" aria-hidden="true"></i> Quản lý lịch</button>
                        <button type="button" onclick="openModal('createRecurringModal')" class="btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm việc định kỳ</button>
                    </div>
                @endcan
            </div>
            <div class="grid grid-cols-2 divide-x divide-slate-100 dark:divide-slate-700 sm:grid-cols-4">
                <div class="px-5 py-4 sm:px-6"><p class="text-xs font-medium text-slate-500 dark:text-slate-400">Cần theo dõi</p><p class="mt-1 text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ count($recurring) }}</p></div>
                <div class="px-5 py-4 sm:px-6"><p class="text-xs font-medium text-slate-500 dark:text-slate-400">Quá hạn</p><p class="mt-1 text-2xl font-bold tabular-nums text-rose-700 dark:text-rose-300">{{ $overdueCount }}</p></div>
                <div class="border-t border-slate-100 px-5 py-4 dark:border-slate-700 sm:border-t-0 sm:px-6"><p class="text-xs font-medium text-slate-500 dark:text-slate-400">Đến hạn hôm nay</p><p class="mt-1 text-2xl font-bold tabular-nums text-amber-700 dark:text-amber-300">{{ $todayCount }}</p></div>
                <div class="border-t border-slate-100 px-5 py-4 dark:border-slate-700 sm:border-t-0 sm:px-6"><p class="text-xs font-medium text-slate-500 dark:text-slate-400">Sắp tới</p><p class="mt-1 text-2xl font-bold tabular-nums text-pcrm-700 dark:text-blue-300">{{ $upcomingCount }}</p></div>
            </div>
        </section>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900" aria-labelledby="recurring-list-title">
            <div class="flex flex-wrap items-end justify-between gap-3 border-b border-slate-100 px-5 py-5 dark:border-slate-700 sm:px-6">
                <div><h2 id="recurring-list-title" class="text-base font-bold text-slate-900 dark:text-white">Lịch công việc</h2><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Theo dõi hạn tiếp theo và đánh dấu khi đã hoàn tất.</p></div>
                <span class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ $today->format('d/m/Y') }} · Hôm nay</span>
            </div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse($recurring as $t)
                    @php
                        $left = $t->daysLeft($today);
                        $isOverdue = $left !== null && $left < 0;
                        $soon = $left !== null && $left >= 0 && $left <= 3;
                    @endphp
                    <article class="flex flex-wrap items-center gap-4 px-5 py-4 transition-colors hover:bg-slate-50 dark:hover:bg-slate-800/40 sm:px-6">
                        <div class="flex h-14 w-14 shrink-0 flex-col items-center justify-center rounded-xl {{ $isOverdue ? 'bg-rose-50 text-rose-700 dark:bg-rose-950 dark:text-rose-300' : ($soon ? 'bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300' : 'bg-blue-50 text-pcrm-700 dark:bg-blue-950 dark:text-blue-200') }}">
                            <span class="text-lg font-bold leading-none tabular-nums">{{ $t->dueDate?->format('d') ?? '—' }}</span><span class="mt-1 text-[10px] font-semibold uppercase">{{ $t->dueDate ? 'Thg '.$t->dueDate->format('m') : 'Chưa có' }}</span>
                        </div>
                        <div class="min-w-0 flex-1 basis-48"><h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ $t->title }}</h3><p class="mt-1 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ $t->basis }}{{ $t->branchName ? ' · '.$t->branchName : '' }}</p></div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $isOverdue ? 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300' : ($soon ? 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300') }}">@if($left === null)Chưa có hạn @elseif($isOverdue)Quá {{ abs($left) }} ngày @elseif($left === 0)Hôm nay @else Còn {{ $left }} ngày @endif</span>
                            @if($t->actionUrl)<a href="{{ $t->actionUrl }}" class="btn-secondary btn-sm">{{ $t->actionLabel }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>@endif
                            @can('resolve-hr-inbox')<button type="button" class="btn-primary btn-sm" data-task-key="{{ $t->key }}" data-task-title="{{ $t->title }}" onclick="openResolveModal(this)"><i class="bi bi-check2" aria-hidden="true"></i> Hoàn tất</button>@endcan
                        </div>
                    </article>
                @empty
                    <x-empty-state mascot title="Chưa có việc định kỳ cần theo dõi" hint="Các công việc đến hạn sẽ xuất hiện tại đây." />
                @endforelse
            </div>
        </section>

        @can('manage-hr-recurring-tasks')
        <section id="recurringManage" class="hidden scroll-mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900" aria-labelledby="recurring-manage-title">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-5 dark:border-slate-700 sm:px-6">
                <div><h2 id="recurring-manage-title" class="text-base font-bold text-slate-900 dark:text-white">Thiết lập lịch định kỳ</h2><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Quản lý ngày đến hạn, nhắc việc và phạm vi áp dụng.</p></div>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $recurringTasks->count() }} công việc</span>
            </div>
            <div class="overflow-x-auto"><table class="table-base min-w-full">
                <thead><tr><th class="table-th" scope="col">Tên công việc</th><th class="table-th" scope="col">Ngày hằng tháng</th><th class="table-th" scope="col">Nhắc trước</th><th class="table-th" scope="col">Chi nhánh</th><th class="table-th" scope="col">Trạng thái</th><th class="table-th" scope="col"><span class="sr-only">Thao tác</span></th></tr></thead>
                <tbody>
                @forelse($recurringTasks as $rt)
                    <tr class="table-tr-hover"><td class="table-td font-semibold">{{ $rt->name }}</td><td class="table-td tabular-nums">Ngày {{ $rt->day_of_month }}</td><td class="table-td">{{ $rt->remind_before_days }} ngày</td><td class="table-td">{{ $rt->branch?->name ?? 'Tất cả chi nhánh' }}</td><td class="table-td"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $rt->is_active ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' }}">{{ $rt->is_active ? 'Đang bật' : 'Đã tắt' }}</span></td>
                    <td class="table-td whitespace-nowrap text-right"><button type="button" class="btn-ghost btn-sm" data-recurring="{{ json_encode(['id' => $rt->id, 'name' => $rt->name, 'day_of_month' => $rt->day_of_month, 'remind_before_days' => $rt->remind_before_days, 'shift_weekend' => $rt->shift_weekend, 'is_active' => $rt->is_active, 'sort_order' => $rt->sort_order, 'owner_user_id' => $rt->owner_user_id, 'target_route' => $rt->target_route, 'branch_id' => $rt->branch_id], JSON_UNESCAPED_UNICODE) }}" data-action="{{ route('hr-recurring-tasks.update', $rt) }}" onclick="openEditRecurringModal(this)">Sửa</button> <button type="button" class="btn-danger btn-sm" onclick="openDeleteRecurringModal('{{ route('hr-recurring-tasks.destroy', $rt) }}', this.dataset.name)" data-name="{{ $rt->name }}">Xoá</button></td></tr>
                @empty
                    <tr><td colspan="6"><x-empty-state compact title="Chưa có lịch định kỳ nào" hint="Thêm công việc để bắt đầu theo dõi." /></td></tr>
                @endforelse
                </tbody>
            </table></div>
        </section>
        @endcan
    </div>
    @can('resolve-hr-inbox')
        @include('hr-inbox.partials.resolve-modal')
    @endcan
    @can('manage-hr-recurring-tasks')
        @include('hr-inbox.partials.recurring-create-modal')
        @include('hr-inbox.partials.recurring-edit-modal')
        @include('hr-inbox.partials.recurring-delete-modal')
    @endcan
    @include('hr.partials.modal-script')
@endsection
