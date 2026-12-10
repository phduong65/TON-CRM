@php
    $tones = [
        'red' => 'text-red-700 dark:text-red-300 border-red-200 dark:border-red-900',
        'amber' => 'text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-900',
        'blue' => 'text-pcrm-700 dark:text-pcrm-300 border-pcrm-200 dark:border-pcrm-900',
        'pink' => 'text-rank-700 dark:text-rank-300 border-rank-200 dark:border-rank-800',
        'slate' => 'text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-700',
    ];
    $zeroTone = 'text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700';
    $canInbox = auth()->user()->can('view-hr-inbox');
    $baseQuery = array_filter(['month' => $month->format('Y-m'), 'branch_id' => $branchId, 'range' => $range]);
    $activeGroup = $events['group'];
@endphp
<div class="card flex flex-col min-h-0" id="hrd-events">
    <div class="shrink-0 px-5 py-4 border-b border-slate-100 dark:border-slate-800 space-y-2">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="font-semibold text-slate-900 dark:text-white"><i class="bi bi-bell me-1" aria-hidden="true"></i>Sự kiện cần chú ý <span class="text-xs font-normal text-slate-600 dark:text-slate-300">({{ $events['total'] }})</span></h3>
            <div class="flex gap-1.5" role="group" aria-label="Khoảng thời gian">
                @foreach([7, 30, 45] as $r)
                    <a href="{{ route('hr-dashboard.events', array_filter(['month' => $month->format('Y-m'), 'branch_id' => $branchId, 'range' => $r, 'group' => $events['group']])).'#hrd-events' }}" @if($range === $r) aria-current="true" @endif
                       class="inline-flex items-center px-3 h-8 rounded-lg text-xs font-medium border focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-pcrm-500 {{ $range === $r ? 'bg-pcrm-700 text-white border-pcrm-700' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700/60' }}">{{ $r }} ngày</a>
                @endforeach
            </div>
        </div>
        <div class="flex gap-1.5 overflow-x-auto snap-x pb-1 -mx-1 px-1" role="group" aria-label="Lọc theo nhóm sự kiện">
            @foreach($events['groups'] as $g)
                @php
                    $tone = $g['count'] > 0 ? ($tones[$g['tone']] ?? $tones['slate']) : $zeroTone;
                    $isActive = $activeGroup === $g['key'];
                    $cls = 'snap-start shrink-0 inline-flex items-center justify-center gap-1.5 rounded-full border px-3 h-8 text-xs font-medium whitespace-nowrap hover:bg-slate-50 dark:hover:bg-slate-800/60 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-pcrm-500 '.$tone.($isActive ? ' ring-2 ring-pcrm-500 bg-slate-50 dark:bg-slate-800/60' : '');
                    $href = route('hr-dashboard.events', $isActive ? $baseQuery : $baseQuery + ['group' => $g['key']]).'#hrd-events';
                @endphp
                <a href="{{ $href }}" class="{{ $cls }}" @if($isActive) aria-current="true" @endif title="{{ $isActive ? 'Bỏ lọc' : 'Lọc danh sách theo '.$g['label'] }}">
                    <i class="bi {{ $g['icon'] }} text-sm" aria-hidden="true"></i>
                    <span class="font-bold tabular-nums">{{ $g['count'] }}</span>
                    <span>{{ $g['label'] }}</span>
                </a>
            @endforeach
        </div>
    </div>

    <div class="px-5 pb-5 pt-4 space-y-5 ">
        @forelse($events['buckets'] as $bucket)
            <section>
                <h4 class="mb-3 text-sm font-semibold {{ $bucket['tone'] === 'red' ? 'text-red-700 dark:text-red-300' : 'text-slate-700 dark:text-slate-200' }}">{{ $bucket['label'] }} ({{ $bucket['count'] }})</h4>
                <ul class="space-y-2">
                    @foreach($bucket['items'] as $row)
                        @include('hr-dashboard.partials.task-card', ['t' => $row['task']])
                    @endforeach
                </ul>
            </section>
        @empty
            <div class="py-10 text-center text-sm text-slate-600 dark:text-slate-300"><i class="bi bi-calendar-check mb-2 block text-2xl" aria-hidden="true"></i>Không có sự kiện nào cần chú ý.</div>
        @endforelse
    </div>
</div>
