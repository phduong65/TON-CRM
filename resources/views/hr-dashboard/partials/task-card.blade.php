@php
    $days = $t->daysLeft($today);
@endphp
<li class="rounded-xl border border-slate-200 border-l-4 {{ $days !== null && $days < 0 ? 'border-l-red-600' : 'border-l-pcrm-600' }} bg-white p-4 dark:border-slate-700 dark:bg-slate-900 sm:p-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0 flex-1 space-y-2">
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="rounded-md bg-slate-100 px-2 py-1 font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200">{{ $t->employeeName ?? 'Toàn công ty' }}</span>
                @if($t->teamName)<span class="text-slate-600 dark:text-slate-300">{{ $t->teamName }}</span>@endif
                @if($t->branchName)<span class="rounded-md bg-pcrm-50 px-2 py-1 text-pcrm-700 dark:bg-pcrm-950/40 dark:text-pcrm-300">{{ $t->branchName }}</span>@endif
            </div>
            <p class="break-words text-sm font-semibold text-slate-900 dark:text-white">{{ $t->title }}</p>
            @if($t->description)<p class="break-words text-sm leading-relaxed text-slate-600 dark:text-slate-300">{{ $t->description }}</p>@endif
            @if($t->basis)<p class="break-words text-xs text-slate-500 dark:text-slate-400"><span class="font-semibold text-slate-700 dark:text-slate-200">Căn cứ:</span> {{ $t->basis }}</p>@endif
        </div>
        <div class="flex shrink-0 items-center gap-3 sm:justify-end">
            @if($t->dueDate)
                <div class="overflow-hidden rounded-lg border border-slate-200 text-center dark:border-slate-700">
                    <p class="bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $t->dueDate->format('m/Y') }}</p>
                    <p class="px-2 text-base font-bold tabular-nums text-slate-900 dark:text-white">{{ $t->dueDate->format('d') }}</p>
                </div>
                <span class="text-xs font-semibold {{ $days < 0 ? 'text-red-700 dark:text-red-300' : 'text-amber-700 dark:text-amber-300' }}">{{ $days < 0 ? 'Quá '.abs($days).' ngày' : ($days === 0 ? 'Hôm nay' : 'Còn '.$days.' ngày') }}</span>
            @endif
        </div>
    </div>
    @if($t->actionUrl && $t->actionLabel)
        <div class="mt-3 flex justify-end"><a href="{{ $t->actionUrl }}" class="btn-secondary btn-sm focus-visible:ring-2 focus-visible:ring-pcrm-500">{{ $t->actionLabel }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
    @endif
</li>
