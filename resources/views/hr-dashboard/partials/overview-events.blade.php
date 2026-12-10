@php
    $dashboardQuery = $dashboardQuery ?? array_filter(['month' => $month->format('Y-m'), 'branch_id' => $branchId, 'range' => $range]);
    $evTiles = [
        'red' => 'bg-red-800',
        'amber' => 'bg-amber-800',
        'blue' => 'bg-blue-800',
        'pink' => 'bg-pink-800',
        'slate' => 'bg-slate-700',
    ];
    $evActive = $events['group'] ?? null;
    $evRows = collect($events['buckets'])->flatMap(fn ($b) => $b['items'])->take(4);
    $evRest = max(0, (int) $events['total'] - $evRows->count());
    $evCanInbox = auth()->user()->can('view-hr-inbox');
@endphp
<section class="card flex h-full min-w-0 flex-col" id="hrd-events" aria-labelledby="hrd-events-title">
    <div class="flex shrink-0 flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-slate-800">
        <div class="min-w-0">
            <h2 id="hrd-events-title" class="font-heading text-base font-semibold text-slate-900 dark:text-white"><i class="bi bi-calendar-event me-1.5" aria-hidden="true"></i>Sự kiện cần chú ý</h2>
            <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">{{ $events['total'] }} sự kiện · {{ $range }} ngày tới và quá hạn</p>
        </div>
        <a href="{{ route('hr-dashboard.events', $dashboardQuery) }}" class="btn-secondary btn-sm focus-visible:ring-2 focus-visible:ring-pcrm-500">Xem tất cả <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
    </div>
    <div class="grid shrink-0 grid-cols-3 gap-2 px-5 pt-4 sm:grid-cols-5" role="group" aria-label="Lọc theo nhóm sự kiện">
        @foreach($events['groups'] as $g)
            @php
                $isActive = $evActive === $g['key'];
                $href = route('hr-dashboard.events', $isActive ? $dashboardQuery : $dashboardQuery + ['group' => $g['key']]).'#hrd-events';
            @endphp
            <a href="{{ $href }}" @if($isActive) aria-current="true" @endif title="{{ $isActive ? 'Bỏ lọc' : 'Lọc danh sách theo '.$g['label'] }}"
               class="flex min-w-0 flex-col gap-1 rounded-lg p-2.5 text-white transition hover:brightness-110 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-pcrm-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-900 {{ $evTiles[$g['tone']] ?? 'bg-slate-700' }} {{ $isActive ? 'ring-2 ring-slate-900 ring-offset-2 dark:ring-white dark:ring-offset-slate-900' : 'dark:ring-1 dark:ring-white/10' }}">
                <i class="bi {{ $g['icon'] }} text-base" aria-hidden="true"></i>
                <span class="font-heading text-2xl font-bold leading-none tabular-nums">{{ $g['count'] }}</span>
                <span class="truncate text-xs text-white/85">{{ $g['label'] }}</span>
            </a>
        @endforeach
    </div>
    <div class="flex flex-1 flex-col px-5 pb-4 pt-2">
        @if($evRows->isEmpty())
            <div class="flex flex-1 flex-col items-center justify-center py-10 text-center text-sm text-slate-600 dark:text-slate-300"><i class="bi bi-calendar-check mb-2 block text-2xl" aria-hidden="true"></i>Không có sự kiện nào cần chú ý.</div>
        @else
            <ul class="flex-1 divide-y divide-slate-100 dark:divide-slate-800">
                @foreach($evRows as $row)
                    @php
                        $t = $row['task'];
                        $d = $row['days'] ?? $t->daysLeft($today);
                        $dueCls = $d === null ? '' : ($d < 0 ? 'bg-red-50 text-red-800 dark:bg-red-950 dark:text-red-200' : ($d === 0 ? 'bg-amber-50 text-amber-800 dark:bg-amber-950 dark:text-amber-200' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200'));
                        $sub = ($t->employeeName ?? 'Toàn công ty').($t->teamName ? ' · '.$t->teamName : ($t->branchName ? ' · '.$t->branchName : ''));
                    @endphp
                    <li class="flex min-w-0 items-center gap-3 py-3">
                        @if($t->dueDate)
                            <div class="w-11 shrink-0 rounded-lg border border-slate-200 bg-slate-50 py-1 text-center dark:border-slate-700 dark:bg-slate-800">
                                <p class="text-[10px] font-semibold leading-none text-slate-600 dark:text-slate-300">Th{{ $t->dueDate->format('m') }}</p>
                                <p class="mt-0.5 text-base font-bold leading-none tabular-nums text-slate-900 dark:text-white">{{ $t->dueDate->format('d') }}</p>
                            </div>
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="line-clamp-2 break-words text-sm font-medium text-slate-900 dark:text-white">{{ $t->title }}</p>
                            <p class="mt-0.5 truncate text-xs text-slate-600 dark:text-slate-300">{{ $sub }}</p>
                        </div>
                        @if($d !== null)
                            <span class="shrink-0 whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold {{ $dueCls }}">{{ $d < 0 ? 'Quá '.abs($d).' ngày' : ($d === 0 ? 'Hôm nay' : 'Còn '.$d.' ngày') }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if($evRest > 0)
                <p class="mt-2 text-xs text-slate-600 dark:text-slate-300">
                    +{{ $evRest }} mục khác
                    @if($evCanInbox)→ <a href="{{ route('hr-inbox.index') }}" class="font-semibold text-pcrm-700 underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-pcrm-500 dark:text-pcrm-300">Việc cần xử lý</a>@else→ <a href="{{ route('hr-dashboard.events', $dashboardQuery) }}" class="font-semibold text-pcrm-700 underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-pcrm-500 dark:text-pcrm-300">Xem tất cả</a>@endif
                </p>
            @endif
        @endif
    </div>
</section>
