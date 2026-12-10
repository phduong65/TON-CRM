<section class="card flex min-h-0 flex-col" id="hrd-urgent">
    <div class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-slate-800">
        <div><h3 class="font-semibold text-slate-900 dark:text-white">Việc cần xử lý gấp <span class="text-red-700 dark:text-red-300">({{ $urgentTotal }})</span></h3><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Các việc gấp chưa xử lý trong phạm vi bạn quản lý</p></div>
        @can('view-hr-inbox')<a href="{{ route('hr-inbox.index') }}" class="btn-secondary btn-sm">Việc cần xử lý <i class="bi bi-arrow-right" aria-hidden="true"></i></a>@endcan
    </div>
    <div class="p-5">
        <ul class="space-y-2">
            @forelse($urgent as $item)
                @include('hr-dashboard.partials.task-card', ['t' => $item['task']])
            @empty
                <li class="py-10 text-center text-sm text-slate-600 dark:text-slate-300"><i class="bi bi-check2-circle mb-2 block text-2xl text-emerald-700 dark:text-emerald-300" aria-hidden="true"></i>Không có việc gấp nào.</li>
            @endforelse
        </ul>
    </div>
</section>
