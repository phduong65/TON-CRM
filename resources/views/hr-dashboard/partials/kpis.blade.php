@php
    $docs = $kpis['docs'];
    $docPct = $docs['total'] > 0 ? (int) floor($docs['complete'] * 100 / $docs['total']) : 0;
    $canPeople = auth()->user()->canAny(['view-employees', 'view-hr-profiles']);
    $canDocs = $canPeople && auth()->user()->can('view-document-compliance');
    $metricUrl = fn (string $metric) => route('hr-dashboard.metric', array_filter(['metric' => $metric, 'month' => $month->format('Y-m'), 'branch_id' => $branchId]));
    $monthLabel = $month->format('m/Y');
    $tileBase = 'relative min-w-0 overflow-hidden rounded-xl p-4 text-white ring-1 ring-black/5 dark:ring-white/10';
    $tileLink = ' transition hover:brightness-110 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-pcrm-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-900';
    $tiles = [
        ['metric' => 'active', 'bg' => 'bg-emerald-800', 'icon' => 'bi-people-fill', 'label' => 'Đang làm', 'value' => (string) $kpis['active'], 'a11y' => $kpis['active'], 'can' => $canPeople, 'span' => ''],
        ['metric' => 'joined', 'bg' => 'bg-blue-800', 'icon' => 'bi-person-plus-fill', 'label' => 'Vào tháng '.$monthLabel, 'value' => ($kpis['joined'] > 0 ? '+' : '').$kpis['joined'], 'a11y' => ($kpis['joined'] > 0 ? '+' : '').$kpis['joined'], 'can' => $canPeople, 'span' => ''],
        ['metric' => 'resigned', 'bg' => 'bg-rose-800', 'icon' => 'bi-person-dash-fill', 'label' => 'Nghỉ tháng '.$monthLabel, 'value' => ($kpis['resigned'] > 0 ? '-' : '').$kpis['resigned'], 'a11y' => ($kpis['resigned'] > 0 ? '-' : '').$kpis['resigned'], 'can' => $canPeople, 'span' => ''],
        ['metric' => 'probation', 'bg' => 'bg-amber-800', 'icon' => 'bi-person-badge-fill', 'label' => 'Thử việc', 'value' => (string) $kpis['probation'], 'a11y' => $kpis['probation'], 'can' => $canPeople, 'span' => ''],
        ['metric' => 'docs', 'bg' => 'bg-purple-800', 'icon' => 'bi-folder-check', 'label' => 'Đủ hồ sơ', 'value' => $docs['complete'].'/'.$docs['total'], 'a11y' => $docs['complete'].'/'.$docs['total'].' ('.$docPct.'%)', 'can' => $canDocs, 'span' => 'col-span-2 md:col-span-1'],
    ];
@endphp
<div class="mb-3 flex items-baseline justify-between gap-3"><h2 id="hrd-kpis-title" class="text-base font-semibold text-slate-900 dark:text-white">Tổng quan nhân sự</h2><span class="text-xs text-slate-600 dark:text-slate-300">Tháng {{ $monthLabel }}</span></div>
<div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5" id="hrd-kpis">
    @foreach($tiles as $tile)
        <{{ $tile['can'] ? 'a' : 'div' }} @if($tile['can']) href="{{ $metricUrl($tile['metric']) }}" @else role="group" @endif aria-label="{{ $tile['label'] }}: {{ $tile['a11y'] }}" class="{{ $tileBase }} {{ $tile['bg'] }} {{ $tile['span'] }}{{ $tile['can'] ? $tileLink : '' }}">
            <i class="bi {{ $tile['icon'] }} pointer-events-none absolute -bottom-2 right-3 text-6xl leading-none text-white/20" aria-hidden="true"></i>
            <p class="relative truncate text-sm text-white/85">{{ $tile['label'] }}</p>
            <p class="relative mt-1 font-heading text-3xl font-bold leading-tight tabular-nums text-white">{{ $tile['value'] }}@if($tile['metric'] === 'docs')<span class="ms-2 align-middle text-xs font-medium text-white/85">{{ $docPct }}%</span>@endif</p>
            @if($tile['metric'] === 'docs')
                <div class="relative mt-2 h-1.5 rounded-full bg-white/20" aria-hidden="true"><div class="h-1.5 w-[var(--w)] rounded-full bg-white" style="--w: {{ $docPct }}%"></div></div>
            @else
                <p class="relative text-xs text-white/80">nhân viên</p>
            @endif
        </{{ $tile['can'] ? 'a' : 'div' }}>
    @endforeach
</div>
