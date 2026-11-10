<section class="dashboard-personal-tasks card" aria-labelledby="personalTasksTitle">
    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-slate-700/70">
        <div class="flex min-w-0 items-center gap-2.5">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-300">
                <i class="bi bi-list-check" aria-hidden="true"></i>
            </span>
            <h2 id="personalTasksTitle" class="truncate text-base font-bold text-slate-900 dark:text-white">Việc cần xử lý</h2>
            @if (($attentionNotificationsCount ?? 0) > 0)
                <span class="rounded-full bg-red-700 px-2 py-0.5 text-[11px] font-bold text-white" aria-label="{{ $attentionNotificationsCount }} việc cần xử lý">{{ $attentionNotificationsCount }}</span>
            @endif
        </div>
        <a href="{{ route('notifications.index') }}" class="shrink-0 text-xs font-semibold text-slate-500 hover:text-red-700 focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700 dark:text-slate-300 dark:hover:text-red-300">
            Xem tất cả <i class="bi bi-arrow-right ml-0.5" aria-hidden="true"></i>
        </a>
    </div>
    @if (isset($attentionNotifications) && $attentionNotifications->isNotEmpty())
        <div class="dashboard-personal-task-list divide-y divide-slate-100 dark:divide-slate-700/70">
            @foreach ($attentionNotifications as $notif)
                <a href="{{ route('notifications.show', $notif) }}" class="dashboard-personal-task flex items-center gap-3 px-5 py-2.5 transition-colors hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-red-700 dark:hover:bg-slate-700/30">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg {{ $notif->typeColor() }}" aria-hidden="true">
                        <i class="bi {{ $notif->typeIcon() }}"></i>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-[13px] {{ $notif->isUnread() ? 'font-bold text-slate-900 dark:text-white' : 'font-semibold text-slate-700 dark:text-slate-200' }}">{{ $notif->title }}</span>
                        <span class="mt-0.5 block truncate text-[11px] text-slate-500 dark:text-slate-400">{{ $notif->body ?: $notif->typeLabel() }}</span>
                    </span>
                    <span class="shrink-0 text-[10px] text-slate-400 dark:text-slate-500">{{ $notif->created_at->diffForHumans(null, true, true) }}</span>
                    <i class="bi bi-chevron-right shrink-0 text-[10px] text-slate-400" aria-hidden="true"></i>
                </a>
            @endforeach
        </div>
    @else
        <div class="flex min-h-48 flex-col items-center justify-center px-5 py-6 text-center">
            <span class="mb-2 flex h-11 w-11 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300"><i class="bi bi-check2-circle text-xl" aria-hidden="true"></i></span>
            <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">Không có việc cần xử lý</p>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Các thông báo khác vẫn có trong mục Thông báo.</p>
        </div>
    @endif
</section>
