@extends('layouts.admin')

@section('title', 'Bảng xếp hạng')
@section('page-title', 'Bảng xếp hạng')
@section('page-subtitle', 'Xếp hạng nhân viên và đội nhóm theo điểm trong kỳ')
@section('breadcrumb', 'Phân tích / Xếp hạng')

@php
    $isAdmin = auth()->user()->hasRole(['admin', 'manager', 'director']);
    $myId = auth()->user()->employee?->id;
    $fmt = fn($n) => rtrim(rtrim(number_format((float) $n, 1, '.', ''), '0'), '.');
    $empSub = fn($e) => trim(($e->branch->name ?? '') . ($e->team ? ' · ' . $e->team->name : ''), ' ·') ?: null;

    // Chuẩn hoá mọi bảng xếp hạng về cùng 1 dạng để partial podium/list dùng chung
    $mapEmp = fn($emp, $score, $surplus, $unit, $sub = null) => [
        'id' => $emp->id,
        'rank' => (int) $emp->rank,
        'name' => $emp->name,
        'sub' => $sub ?? $empSub($emp),
        'score' => $fmt($score),
        'surplus' => (float) $surplus > 0 ? $fmt($surplus) : 0,
        'unit' => $unit,
        'zone' => $emp->zone ?: 'green',
        'url' => route('employees.show', $emp),
        'employee' => $emp,
    ];

    $boards = [
        'alltime' => $employees->map(fn($e) => $mapEmp($e, $e->alltime_score ?? 0, $e->alltime_surplus ?? 0, 'đ'))->all(),
        'teams' => $teams->values()->map(fn($t, $i) => [
            'id' => null,
            'rank' => $i + 1,
            'name' => $t->name,
            'sub' => ($t->branch->name ?? '—') . ' · ' . ($t->employees_count ?? 0) . ' TV',
            'score' => $fmt($t->average_score ?? 0),
            'surplus' => 0,
            'unit' => 'TB',
            'zone' => null,
            'url' => null,
            'employee' => null,
        ])->all(),
        'monthly' => $monthlyRanking->map(fn($e) => $mapEmp($e, $e->display_score, $e->surplus_points ?? 0, 'đ'))->all(),
        'yearly' => $yearlyRanking->map(fn($e) => $mapEmp($e, $e->display_score, $e->surplus_points ?? 0, 'TB',
            $e->months_logged . ' tháng' . ($e->months_in_red > 0 ? ' · ' . $e->months_in_red . ' tháng redzone' : '')))->all(),
    ];

    $monthLabel = str_pad($evalMonth, 2, '0', STR_PAD_LEFT) . '/' . $evalYear;
    $tabs = [
        'alltime' => ['icon' => 'bi-infinity', 'label' => 'Tổng', 'title' => 'Điểm tích luỹ', 'desc' => 'Trung bình điểm các tháng · Zone theo tháng hiện tại', 'champ' => 'Quán quân', 'empty' => 'Chưa có dữ liệu xếp hạng'],
        'monthly' => ['icon' => 'bi-calendar-month', 'label' => 'Tháng', 'title' => 'Tháng ' . $monthLabel, 'desc' => 'Điểm cuối kỳ của tháng', 'champ' => 'NV xuất sắc tháng', 'empty' => 'Chưa có dữ liệu điểm tháng ' . $monthLabel],
        'yearly' => ['icon' => 'bi-calendar2-check', 'label' => 'Năm', 'title' => 'Năm ' . $evalYearOnly, 'desc' => 'Điểm trung bình/tháng trong năm', 'champ' => 'NV xuất sắc năm', 'empty' => 'Chưa có dữ liệu điểm năm ' . $evalYearOnly],
        'teams' => ['icon' => 'bi-people-fill', 'label' => 'Đội nhóm', 'title' => 'Đội nhóm', 'desc' => 'Theo điểm trung bình thành viên', 'champ' => 'Đội vô địch', 'empty' => 'Chưa có dữ liệu đội nhóm'],
    ];
@endphp

@push('styles')
    <style>
        /* ── Hero ─────────────────────────────────────────── */
        .rk-hero { position: relative; overflow: hidden; border-radius: 1.25rem; padding: 1.25rem 1rem 1rem;
            background: radial-gradient(120% 140% at 50% 0%, #fde68a 0%, #f59e0b 35%, #b45309 70%, #78350f 100%);
            color: #fff; box-shadow: 0 18px 40px -22px rgb(180 83 9 / .7); }
        .dark .rk-hero { background: radial-gradient(120% 140% at 50% 0%, #92400e 0%, #451a03 55%, #1c1917 100%); }
        .rk-hero::before { content: ""; position: absolute; inset: 0; pointer-events: none; opacity: .18;
            background: repeating-conic-gradient(from 0deg at 50% 0%, #fff 0deg 6deg, transparent 6deg 18deg); }
        .rk-hero > * { position: relative; }
        .rk-hero h1 { font-size: 1.375rem; font-weight: 900; letter-spacing: -.01em; line-height: 1.15; text-shadow: 0 2px 10px rgb(0 0 0 / .25); }
        .rk-hero p { font-size: .75rem; opacity: .85; }
        .rk-hero-trophy { font-size: 2.25rem; line-height: 1; filter: drop-shadow(0 6px 10px rgb(0 0 0 / .3)); animation: rk-float 3s ease-in-out infinite; }

        /* ── Tabs (segmented) ─────────────────────────────── */
        .rk-tabs { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .25rem; margin-top: 1rem;
            padding: .25rem; border-radius: 9999px; background: rgb(0 0 0 / .22); backdrop-filter: blur(6px); }
        .rk-tab { display: flex; align-items: center; justify-content: center; gap: .35rem; min-height: 2.25rem;
            padding: .4rem .25rem; border-radius: 9999px; font-size: .75rem; font-weight: 700; color: rgb(255 255 255 / .85);
            white-space: nowrap; transition: background .2s, color .2s; }
        .rk-tab:hover { color: #fff; }
        .rk-tab[aria-selected="true"] { background: #fff; color: #92400e; box-shadow: 0 4px 12px -4px rgb(0 0 0 / .35); }
        .dark .rk-tab[aria-selected="true"] { background: #fbbf24; color: #1c1917; }

        /* ── Podium ───────────────────────────────────────── */
        .rk-podium { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); align-items: end; gap: .5rem;
            max-width: 46rem; margin: 1.75rem auto 0; }
        .rk-podium:has(> :only-child) { grid-template-columns: minmax(0, 12rem); justify-content: center; }
        .rk-podium-col { display: flex; flex-direction: column; align-items: center; min-width: 0; animation: rk-rise .6s cubic-bezier(.2,.9,.3,1.2) both; }
        .rk-podium-person { display: flex; flex-direction: column; align-items: center; text-align: center; width: 100%;
            min-width: 0; padding: 0 .125rem .5rem; text-decoration: none; position: relative; }
        .rk-crown { font-size: 1.75rem; line-height: 1; margin-bottom: -.35rem; position: relative; z-index: 2;
            filter: drop-shadow(0 3px 4px rgb(0 0 0 / .25)); animation: rk-float 2.6s ease-in-out infinite; }
        .rk-avatar-ring { position: relative; display: inline-flex; padding: 3px; border-radius: 9999px;
            background: var(--rk-ring); box-shadow: 0 8px 22px -8px var(--rk-glow); }
        .rk-avatar { width: 3.5rem; height: 3.5rem; border: 3px solid #fff; }
        .dark .rk-avatar { border-color: var(--color-slate-900); }
        .rk-gold .rk-avatar { width: 4.5rem; height: 4.5rem; }
        .rk-avatar-text { font-size: 1.05rem; }
        .rk-avatar-fallback { background: var(--rk-soft); color: var(--rk-ink); }
        .rk-medal-badge { position: absolute; bottom: -.35rem; left: 50%; transform: translateX(-50%);
            min-width: 1.5rem; height: 1.5rem; padding: 0 .35rem; border-radius: 9999px; display: grid; place-items: center;
            font-size: .75rem; font-weight: 900; color: #fff; background: var(--rk-ring); border: 2px solid #fff; }
        .dark .rk-medal-badge { border-color: var(--color-slate-900); }
        .rk-podium-name { margin-top: .6rem; max-width: 100%; font-size: .8125rem; font-weight: 800; line-height: 1.2;
            color: var(--color-slate-800); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; word-break: break-word; }
        .dark .rk-podium-name { color: #fff; }
        .rk-podium-sub { max-width: 100%; font-size: .6875rem; color: var(--color-slate-400); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .rk-podium-score { margin-top: .25rem; font-size: 1.125rem; font-weight: 900; color: var(--rk-ink); font-variant-numeric: tabular-nums; }
        .rk-podium-score small { font-size: .625rem; font-weight: 600; margin-left: 2px; opacity: .7; }
        .rk-podium-surplus { font-size: .625rem; font-weight: 700; color: #10b981; }
        .rk-pedestal { width: 100%; display: flex; flex-direction: column; align-items: center; justify-content: flex-start; gap: .1rem;
            padding-top: .5rem; border-radius: .875rem .875rem .25rem .25rem; background: var(--rk-ped); color: #fff;
            box-shadow: inset 0 2px 0 rgb(255 255 255 / .35), 0 14px 26px -16px var(--rk-glow); }
        .rk-pedestal-icon { font-size: 1.25rem; line-height: 1; }
        .rk-pedestal-num { font-size: 2rem; font-weight: 900; line-height: 1; text-shadow: 0 2px 6px rgb(0 0 0 / .25); }
        .rk-pedestal-label { font-size: .5625rem; font-weight: 800; text-transform: uppercase; letter-spacing: .06em;
            padding: .15rem .5rem; margin-top: .2rem; border-radius: 9999px; background: rgb(0 0 0 / .18); text-align: center; }
        .rk-gold   { --rk-ring: linear-gradient(135deg,#fde68a,#f59e0b,#b45309); --rk-ped: linear-gradient(180deg,#fbbf24,#d97706); --rk-glow: rgb(217 119 6 / .7); --rk-soft:#fef3c7; --rk-ink:#b45309; }
        .rk-silver { --rk-ring: linear-gradient(135deg,#f1f5f9,#94a3b8,#475569); --rk-ped: linear-gradient(180deg,#cbd5e1,#64748b); --rk-glow: rgb(71 85 105 / .6); --rk-soft:#e2e8f0; --rk-ink:#475569; }
        .rk-bronze { --rk-ring: linear-gradient(135deg,#fed7aa,#ea580c,#7c2d12); --rk-ped: linear-gradient(180deg,#fb923c,#c2410c); --rk-glow: rgb(194 65 12 / .6); --rk-soft:#ffedd5; --rk-ink:#c2410c; }
        .dark .rk-silver { --rk-ink:#cbd5e1; --rk-soft:#334155; } .dark .rk-gold { --rk-ink:#fbbf24; --rk-soft:#451a03; } .dark .rk-bronze { --rk-ink:#fb923c; --rk-soft:#431407; }
        .rk-gold .rk-pedestal { height: 7.5rem; } .rk-silver .rk-pedestal { height: 5.5rem; } .rk-bronze .rk-pedestal { height: 4.25rem; }
        .rk-gold .rk-podium-person { padding-bottom: .75rem; }

        /* ── List ─────────────────────────────────────────── */
        .rk-list { display: grid; grid-template-columns: minmax(0, 1fr); gap: .5rem; }
        .rk-row-wrap { animation: rk-fade .35s ease both; }
        .rk-row { display: flex; align-items: center; gap: .75rem; padding: .625rem .75rem; border-radius: 1rem; min-width: 0;
            background: var(--color-white); border: 1px solid var(--color-slate-200); position: relative; overflow: hidden;
            transition: transform .15s, box-shadow .15s; text-decoration: none; }
        .rk-row::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 3px; background: var(--rk-zone, transparent); }
        .rk-row:hover { transform: translateY(-1px); box-shadow: 0 10px 22px -14px rgb(0 0 0 / .35); }
        .dark .rk-row { background: var(--color-slate-800); border-color: var(--color-slate-700); }
        .rk-row-me { border-color: #f59e0b; background: linear-gradient(90deg, #fffbeb, #fff); box-shadow: 0 0 0 2px rgb(245 158 11 / .25); }
        .dark .rk-row-me { background: linear-gradient(90deg, rgb(120 53 15 / .35), var(--color-slate-800)); border-color: #b45309; }
        .rk-row-rank { flex: 0 0 auto; width: 2rem; height: 2rem; border-radius: .625rem; display: grid; place-items: center;
            font-size: .8125rem; font-weight: 900; color: var(--color-slate-500); background: var(--color-slate-100); font-variant-numeric: tabular-nums; }
        .dark .rk-row-rank { background: var(--color-slate-700); color: var(--color-slate-300); }
        .rk-zone-green { --rk-zone: #10b981; } .rk-zone-yellow { --rk-zone: #eab308; } .rk-zone-orange { --rk-zone: #f97316; } .rk-zone-red { --rk-zone: #f43f5e; }
        .rk-zone-dot { width: .5rem; height: .5rem; border-radius: 9999px; background: var(--rk-zone); flex: 0 0 auto; box-shadow: 0 0 0 3px color-mix(in srgb, var(--rk-zone) 20%, transparent); }
        .rk-me-tag { flex: 0 0 auto; font-size: .625rem; font-weight: 800; padding: .05rem .4rem; border-radius: 9999px; background: #f59e0b; color: #fff; }

        /* ── Me card / misc ───────────────────────────────── */
        .rk-me-card { display: flex; align-items: center; gap: .75rem; padding: .75rem 1rem; border-radius: 1rem;
            background: linear-gradient(90deg, #fffbeb, #fef3c7); border: 1px solid #fde68a; }
        .dark .rk-me-card { background: linear-gradient(90deg, rgb(120 53 15 / .35), rgb(69 26 3 / .4)); border-color: #78350f; }
        .rk-filter { display: flex; align-items: center; gap: .5rem; justify-content: center; margin-top: .75rem; }
        .rk-filter.hidden { display: none; }
        .rk-filter select { min-width: 7rem; border-radius: 9999px; border: 0; padding: .4rem 2rem .4rem .9rem; font-size: .8125rem; font-weight: 700;
            background-color: rgb(255 255 255 / .95); color: #78350f; }
        .dark .rk-filter select { background-color: rgb(0 0 0 / .35); color: #fde68a; }
        .rk-panel-head h2 { font-size: 1rem; font-weight: 800; }

        @keyframes rk-rise { from { opacity: 0; transform: translateY(24px) scale(.96); } to { opacity: 1; transform: none; } }
        @keyframes rk-fade { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        @keyframes rk-float { 0%,100% { transform: translateY(0); } 50% { transform: translateY(-4px); } }
        @media (prefers-reduced-motion: reduce) {
            .rk-podium-col, .rk-row-wrap, .rk-crown, .rk-hero-trophy { animation: none !important; }
        }

        /* ── Desktop (MacBook Air & lớn hơn) ─────────────── */
        @media (min-width: 640px) {
            .rk-hero { padding: 1.75rem 1.75rem 1.5rem; border-radius: 1.5rem; }
            .rk-hero h1 { font-size: 1.875rem; }
            .rk-hero p { font-size: .875rem; }
            .rk-hero-trophy { font-size: 3rem; }
            .rk-tabs { max-width: 32rem; margin-left: auto; margin-right: auto; }
            .rk-tab { font-size: .8125rem; min-height: 2.5rem; }
            .rk-podium { gap: 1rem; margin-top: 2.25rem; }
            .rk-avatar { width: 4.5rem; height: 4.5rem; }
            .rk-gold .rk-avatar { width: 6rem; height: 6rem; }
            .rk-avatar-text { font-size: 1.5rem; }
            .rk-crown { font-size: 2.5rem; }
            .rk-podium-name { font-size: 1rem; }
            .rk-podium-sub { font-size: .75rem; }
            .rk-podium-score { font-size: 1.5rem; }
            .rk-gold .rk-pedestal { height: 9.5rem; } .rk-silver .rk-pedestal { height: 7rem; } .rk-bronze .rk-pedestal { height: 5.5rem; }
            .rk-pedestal-num { font-size: 2.75rem; }
            .rk-pedestal-icon { font-size: 1.5rem; }
            .rk-pedestal-label { font-size: .6875rem; }
        }
        @media (min-width: 1024px) {
            .rk-list { grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: .75rem; }
        }
    </style>
@endpush

@section('content')
    {{-- ══ Hero + tabs ═══════════════════════════════════════════════════════ --}}
    <section class="rk-hero mb-4 sm:mb-6">
        <div class="flex items-center justify-center gap-3 text-center">
            <span class="rk-hero-trophy select-none" aria-hidden="true">🏆</span>
            <div class="text-left">
                <h1>Bục vinh danh</h1>
                <p>Vinh danh những cá nhân & đội nhóm xuất sắc nhất</p>
            </div>
        </div>

        <div class="rk-tabs" role="tablist">
            @foreach ($tabs as $key => $tab)
                <button type="button" class="rk-tab" role="tab" id="rtab-{{ $key }}" aria-controls="ranking-panel-{{ $key }}"
                    aria-selected="false" onclick="showRankTab('{{ $key }}')">
                    <i class="bi {{ $tab['icon'] }}"></i><span>{{ $tab['label'] }}</span>
                </button>
            @endforeach
        </div>

        {{-- Bộ lọc kỳ — chỉ hiện ở tab tương ứng --}}
        <form method="GET" action="{{ route('rankings.index') }}" class="rk-filter hidden" data-filter-for="monthly"
            onsubmit="setTab('monthly')">
            <input type="hidden" name="eval_year_only" value="{{ $evalYearOnly }}">
            <input type="hidden" name="eval_year" id="eval_year_hidden" value="{{ $evalYear }}">
            <label for="rk-month" class="text-xs font-semibold opacity-90">Tháng</label>
            <select id="rk-month" name="eval_month" class="form-select"
                onchange="syncMonthYear(this); setTab('monthly'); this.form.submit()">
                @foreach ($monthOptions as $opt)
                    <option value="{{ $opt['month'] }}" data-year="{{ $opt['year'] }}"
                        {{ $opt['month'] == $evalMonth && $opt['year'] == $evalYear ? 'selected' : '' }}>{{ $opt['label'] }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="btn-secondary btn-sm">Xem</button></noscript>
        </form>
        <form method="GET" action="{{ route('rankings.index') }}" class="rk-filter hidden" data-filter-for="yearly"
            onsubmit="setTab('yearly')">
            <input type="hidden" name="eval_month" value="{{ $evalMonth }}">
            <input type="hidden" name="eval_year" value="{{ $evalYear }}">
            <label for="rk-year" class="text-xs font-semibold opacity-90">Năm</label>
            <select id="rk-year" name="eval_year_only" class="form-select" onchange="setTab('yearly'); this.form.submit()">
                @foreach ($yearOptions as $y)
                    <option value="{{ $y }}" {{ $y == $evalYearOnly ? 'selected' : '' }}>{{ $y }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="btn-secondary btn-sm">Xem</button></noscript>
        </form>
    </section>

    {{-- ══ Panels ═════════════════════════════════════════════════════════════ --}}
    @foreach ($tabs as $key => $tab)
        @php
            $items = $boards[$key];
            $me = $myId ? collect($items)->firstWhere('id', $myId) : null;
        @endphp
        <section id="ranking-panel-{{ $key }}" class="ranking-panel hidden" role="tabpanel" aria-labelledby="rtab-{{ $key }}">
            <div class="card">
                <div class="card-body">
                    <div class="rk-panel-head flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="text-slate-900 dark:text-white truncate">{{ $tab['title'] }}</h2>
                            <p class="text-xs text-slate-400 mt-0.5">{{ $tab['desc'] }}</p>
                        </div>
                        <span class="shrink-0 text-xs font-semibold text-slate-500 dark:text-slate-300 bg-slate-100 dark:bg-slate-700 px-2.5 py-1 rounded-full">
                            {{ count($items) }} {{ $key === 'teams' ? 'đội' : 'NV' }}
                        </span>
                    </div>

                    @include('rankings.partials.podium', ['items' => $items, 'isAdmin' => $isAdmin, 'champLabel' => $tab['champ']])

                    @if ($me)
                        <div class="rk-me-card mt-5">
                            <span class="text-2xl select-none" aria-hidden="true">{{ $me['rank'] <= 3 ? '🎉' : '🎯' }}</span>
                            <div class="flex-1 min-w-0">
                                <p class="text-xs font-semibold text-amber-700 dark:text-amber-300">Vị trí của bạn</p>
                                <p class="text-sm font-bold text-slate-800 dark:text-white">
                                    Hạng {{ $me['rank'] }} / {{ count($items) }}
                                    @if ($me['rank'] <= 3)
                                        <span class="font-normal text-slate-500 dark:text-slate-300">— bạn đang trong top 3!</span>
                                    @endif
                                </p>
                            </div>
                            @if ($me['rank'] > 3)
                                <button type="button" class="btn-secondary btn-sm shrink-0" onclick="scrollToMe('{{ $key }}')">
                                    <i class="bi bi-geo-alt"></i> Xem
                                </button>
                            @endif
                        </div>
                    @endif

                    @if (count($items) > 3)
                        <div class="flex items-center gap-3 mt-6 mb-3">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Bảng xếp hạng</span>
                            <span class="flex-1 h-px bg-slate-200 dark:bg-slate-700"></span>
                            @if ($key !== 'teams')
                                <span class="hidden sm:flex items-center gap-2 text-[11px] text-slate-400">
                                    <span class="rk-zone-green rk-zone-dot"></span>An toàn
                                    <span class="rk-zone-yellow rk-zone-dot"></span>Cố gắng
                                    <span class="rk-zone-orange rk-zone-dot"></span>Cảnh báo
                                    <span class="rk-zone-red rk-zone-dot"></span>Redzone
                                </span>
                            @endif
                        </div>
                    @endif

                    @include('rankings.partials.list', ['items' => $items, 'isAdmin' => $isAdmin, 'myId' => $myId,
                        'panel' => $key, 'emptyText' => $tab['empty']])

                    @if ($isAdmin && $key !== 'teams' && count($items))
                        <p class="text-[11px] text-slate-400 mt-4"><span class="font-semibold text-emerald-500">HS</span> = Hiệu số (điểm thưởng vượt mức tối đa)</p>
                    @endif
                </div>
            </div>
        </section>
    @endforeach

    <script>
        const rankTabs = @json(array_keys($tabs));

        function showRankTab(tab) {
            if (!rankTabs.includes(tab)) tab = 'alltime';
            rankTabs.forEach(t => {
                document.getElementById('ranking-panel-' + t).classList.toggle('hidden', t !== tab);
                document.getElementById('rtab-' + t).setAttribute('aria-selected', t === tab ? 'true' : 'false');
            });
            document.querySelectorAll('[data-filter-for]').forEach(f => f.classList.toggle('hidden', f.dataset.filterFor !== tab));
            try { history.replaceState(null, '', '#' + tab); } catch (e) {}
        }

        function setTab(tab) {
            try { sessionStorage.setItem('rankingTab', tab); } catch (e) {}
        }

        function syncMonthYear(sel) {
            document.getElementById('eval_year_hidden').value = sel.options[sel.selectedIndex].getAttribute('data-year');
        }

        function scrollToMe(tab) {
            const el = document.getElementById('rk-me-' + tab);
            if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        document.addEventListener('DOMContentLoaded', function() {
            let saved = null;
            try { saved = sessionStorage.getItem('rankingTab'); sessionStorage.removeItem('rankingTab'); } catch (e) {}
            showRankTab(saved || location.hash.slice(1) || 'alltime');
        });
    </script>
@endsection
