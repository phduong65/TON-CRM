@php
    $dashboardQuery = $dashboardQuery ?? array_filter(['month' => $month->format('Y-m'), 'branch_id' => $branchId, 'range' => $range]);
    $urRows = collect($urgent)->take(4);
@endphp
<section class="card flex h-full min-w-0 flex-col" id="hrd-urgent" aria-labelledby="hrd-urgent-title">
    <div class="flex shrink-0 flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-slate-800">
        <div class="min-w-0">
            <h2 id="hrd-urgent-title" class="font-heading text-base font-semibold text-slate-900 dark:text-white"><i class="bi bi-exclamation-triangle me-1.5" aria-hidden="true"></i>Việc cần xử lý gấp</h2>
            <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">{{ $urgentTotal }} việc chưa xử lý</p>
        </div>
        <a href="{{ route('hr-dashboard.urgent', $dashboardQuery) }}" class="btn-secondary btn-sm focus-visible:ring-2 focus-visible:ring-pcrm-500">Xem tất cả <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
    </div>
    <div class="flex flex-1 flex-col px-5 pb-4 pt-2">
        @if($urRows->isEmpty())
            <div class="flex flex-1 flex-col items-center justify-center py-10 text-center text-sm text-slate-600 dark:text-slate-300"><i class="bi bi-check2-circle mb-2 block text-2xl text-emerald-700 dark:text-emerald-300" aria-hidden="true"></i>Không có việc gấp nào.</div>
        @else
            <ul class="flex-1 divide-y divide-slate-100 dark:divide-slate-800">
                @foreach($urRows as $item)
                    @php
                        $t = $item['task'];
                        $d = $t->daysLeft($today);
                        $dot = $d === null ? 'bg-slate-500' : ($d < 0 ? 'bg-red-700' : ($d === 0 ? 'bg-amber-600' : 'bg-slate-500'));
                        $dueCls = $d === null ? '' : ($d < 0 ? 'bg-red-50 text-red-800 dark:bg-red-950 dark:text-red-200' : ($d === 0 ? 'bg-amber-50 text-amber-800 dark:bg-amber-950 dark:text-amber-200' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200'));
                        $sub = trim(($t->employeeName ?? $t->teamName ?? 'Toàn công ty').($t->dueDate ? ' · Hạn '.$t->dueDate->format('d/m/Y') : ''));
                    @endphp
                    <li class="flex min-w-0 items-start gap-3 py-3">
                        <span class="mt-1.5 size-2.5 shrink-0 rounded-full {{ $dot }}" aria-hidden="true"></span>
                        <div class="min-w-0 flex-1">
                            <p class="line-clamp-2 break-words text-sm font-medium text-slate-900 dark:text-white">{{ $t->title }}</p>
                            <p class="mt-0.5 truncate text-xs text-slate-600 dark:text-slate-300">{{ $sub }}</p>
                            @if($t->actionUrl && $t->actionLabel)
                                <a href="{{ $t->actionUrl }}" class="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-pcrm-700 underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-pcrm-500 dark:text-pcrm-300">{{ $t->actionLabel }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                            @endif
                        </div>
                        @if($d !== null)
                            <span class="shrink-0 whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold {{ $dueCls }}">{{ $d < 0 ? 'Quá '.abs($d).' ngày' : ($d === 0 ? 'Hôm nay' : 'Còn '.$d.' ngày') }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if($urgentTotal > $urRows->count())
                <p class="mt-2 text-xs text-slate-600 dark:text-slate-300">+{{ $urgentTotal - $urRows->count() }} việc khác → <a href="{{ route('hr-dashboard.urgent', $dashboardQuery) }}" class="font-semibold text-pcrm-700 underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-pcrm-500 dark:text-pcrm-300">Xem tất cả</a></p>
            @endif
        @endif
    </div>
</section>
