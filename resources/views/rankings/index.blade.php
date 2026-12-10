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

    // Dữ liệu chỉ dùng để xem thử, không ghi vào hệ thống điểm.
    $isDemo = $isAdmin && request()->boolean('demo');
    if ($isDemo) {
        $demoEmployees = collect([
            ['Trần Trung Lễ (mẫu)', 'CN 43 Nguyễn Huệ · Bếp', 100],
            ['Quách Tiểu Nhật (mẫu)', 'CN 43 Nguyễn Huệ · Bar', 99],
            ['Nguyễn Thị Phương Dung (mẫu)', 'Văn Phòng Hai Bà Trưng · Văn Phòng', 98],
            ['Phạm Anh Khoa (mẫu)', 'CN 43 Nguyễn Huệ · Nhà hàng', 96],
        ])->map(fn ($row, $i) => ['id' => null, 'rank' => $i + 1, 'name' => $row[0], 'sub' => $row[1], 'score' => (string) $row[2], 'surplus' => 0, 'unit' => 'đ', 'zone' => 'green', 'url' => null, 'employee' => null, 'demo_person' => true])->all();
        $boards['alltime'] = $boards['monthly'] = $boards['yearly'] = $demoEmployees;
        $boards['teams'] = collect(['Bếp', 'Bar', 'Nhà hàng'])->map(fn ($name, $i) => ['id' => null, 'rank' => $i + 1, 'name' => $name.' (mẫu)', 'sub' => 'CN 43 Nguyễn Huệ', 'score' => (string) (100 - $i), 'surplus' => 0, 'unit' => 'TB', 'zone' => null, 'url' => null, 'employee' => null])->all();
    }

    $monthLabel = str_pad($evalMonth, 2, '0', STR_PAD_LEFT) . '/' . $evalYear;
    $tabs = [
        'alltime' => ['icon' => 'bi-infinity', 'label' => 'Tổng', 'title' => 'Điểm tích luỹ', 'desc' => 'Trung bình điểm các tháng · Zone theo tháng hiện tại', 'champ' => 'Quán quân', 'empty' => 'Chưa có dữ liệu xếp hạng'],
        'monthly' => ['icon' => 'bi-calendar-month', 'label' => 'Tháng', 'title' => 'Tháng ' . $monthLabel, 'desc' => 'Điểm cuối kỳ của tháng', 'champ' => 'NV xuất sắc tháng', 'empty' => 'Chưa có dữ liệu điểm tháng ' . $monthLabel],
        'yearly' => ['icon' => 'bi-calendar2-check', 'label' => 'Năm', 'title' => 'Năm ' . $evalYearOnly, 'desc' => 'Điểm trung bình/tháng trong năm', 'champ' => 'NV xuất sắc năm', 'empty' => 'Chưa có dữ liệu điểm năm ' . $evalYearOnly],
        'teams' => ['icon' => 'bi-people-fill', 'label' => 'Đội nhóm', 'title' => 'Đội nhóm', 'desc' => 'Theo điểm trung bình thành viên', 'champ' => 'Đội vô địch', 'empty' => 'Chưa có dữ liệu đội nhóm'],
    ];
@endphp

@section('content')
    @if($isAdmin)
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm dark:border-slate-700 dark:bg-slate-800">
            <span class="text-slate-600 dark:text-slate-300">{{ $isDemo ? 'Đang xem dữ liệu mẫu để kiểm tra giao diện.' : 'Kiểm tra bố cục với dữ liệu mẫu.' }}</span>
            <a class="btn-secondary btn-sm" href="{{ route('rankings.index', $isDemo ? [] : ['demo' => 1]) }}">{{ $isDemo ? 'Xem dữ liệu thực tế' : 'Xem dữ liệu mẫu' }}</a>
        </div>
    @endif
    {{-- Bục vinh danh và bộ lọc --}}
    <div class="relative mb-4 overflow-hidden rounded-2xl bg-gradient-to-b from-amber-400 via-amber-500 to-amber-800 px-4 py-5 text-white shadow-lg sm:py-6">
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 opacity-25" style="background: repeating-conic-gradient(from 246deg at 50% 0%, transparent 0deg 13deg, rgba(255,255,255,.65) 13deg 18deg, transparent 18deg 28deg);"></div>
        <div class="relative mx-auto flex max-w-xl flex-col items-center gap-4 text-center">
            <div class="flex items-center gap-3 text-left">
                <img src="{{ asset('images/ranking-trophy-2d.png') }}" alt="" aria-hidden="true" class="h-14 w-14 object-contain">
                <div><h2 class="text-2xl font-bold leading-tight text-white">Bục vinh danh</h2><p class="mt-1 text-xs font-medium text-white/90 sm:text-sm">Vinh danh những cá nhân &amp; đội nhóm xuất sắc nhất</p></div>
            </div>
            <div class="grid w-full grid-cols-4 gap-1 rounded-full bg-amber-950/35 p-1" role="tablist" aria-label="Loại bảng xếp hạng">
            @foreach ($tabs as $key => $tab)
                <button type="button" role="tab" id="rtab-{{ $key }}" aria-controls="ranking-panel-{{ $key }}"
                    aria-selected="false" onclick="showRankTab('{{ $key }}')"
                    class="flex min-h-9 items-center justify-center gap-1.5 whitespace-nowrap rounded-full px-2 text-xs font-semibold text-white transition-colors hover:bg-white/15 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white aria-selected:bg-white aria-selected:text-amber-800 aria-selected:shadow-md sm:text-sm">
                    <i class="bi {{ $tab['icon'] }}" aria-hidden="true"></i><span>{{ $tab['label'] }}</span>
                </button>
            @endforeach
            </div>
        </div>
    </div>
    <div class="mb-4 flex justify-end">
        {{-- Bộ lọc kỳ — chỉ hiện ở tab tương ứng --}}
        <form method="GET" action="{{ route('rankings.index') }}" class="hidden items-center gap-2" data-filter-for="monthly"
            onsubmit="setTab('monthly')">
            <input type="hidden" name="demo" value="{{ $isDemo ? 1 : 0 }}"><input type="hidden" name="search" value="{{ request('search') }}">
            <input type="hidden" name="eval_year_only" value="{{ $evalYearOnly }}">
            <input type="hidden" name="eval_year" id="eval_year_hidden" value="{{ $evalYear }}">
            <label for="rk-month" class="form-label mb-0">Tháng</label>
            <select id="rk-month" name="eval_month" class="form-input h-9 text-sm w-auto"
                onchange="syncMonthYear(this); setTab('monthly'); this.form.submit()">
                @foreach ($monthOptions as $opt)
                    <option value="{{ $opt['month'] }}" data-year="{{ $opt['year'] }}"
                        {{ $opt['month'] == $evalMonth && $opt['year'] == $evalYear ? 'selected' : '' }}>{{ $opt['label'] }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="btn-secondary btn-sm">Xem</button></noscript>
        </form>
        <form method="GET" action="{{ route('rankings.index') }}" class="hidden items-center gap-2" data-filter-for="yearly"
            onsubmit="setTab('yearly')">
            <input type="hidden" name="demo" value="{{ $isDemo ? 1 : 0 }}"><input type="hidden" name="search" value="{{ request('search') }}">
            <input type="hidden" name="eval_month" value="{{ $evalMonth }}">
            <input type="hidden" name="eval_year" value="{{ $evalYear }}">
            <label for="rk-year" class="form-label mb-0">Năm</label>
            <select id="rk-year" name="eval_year_only" class="form-input h-9 text-sm w-auto" onchange="setTab('yearly'); this.form.submit()">
                @foreach ($yearOptions as $y)
                    <option value="{{ $y }}" {{ $y == $evalYearOnly ? 'selected' : '' }}>{{ $y }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="btn-secondary btn-sm">Xem</button></noscript>
        </form>
    </div>

    {{-- ══ Panels ═════════════════════════════════════════════════════════════ --}}
    @foreach ($tabs as $key => $tab)
        @php
            $items = $boards[$key];
            $me = $myId ? collect($items)->firstWhere('id', $myId) : null;
            $search = trim((string) request('search', ''));
            $filteredItems = collect($items)->filter(fn ($item) => $search === '' || \Illuminate\Support\Str::contains(mb_strtolower($item['name'].' '.($item['sub'] ?? '')), mb_strtolower($search)))->values();
            $leaders = collect($items)->where('rank', 1)->count();
            $topScore = count($items) ? max(array_column($items, 'score')) : null;
            $averageScore = count($items) ? collect($items)->avg(fn ($item) => (float) $item['score']) : null;
        @endphp
        <section id="ranking-panel-{{ $key }}" class="ranking-panel hidden" role="tabpanel" aria-labelledby="rtab-{{ $key }}">
            <div class="card">
                <div class="card-header flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ $tab['title'] }}</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">{{ $tab['desc'] }}</p>
                    </div>
                    <span class="badge badge-neutral shrink-0 tabular-nums">
                        {{ count($items) }} {{ $key === 'teams' ? 'đội' : 'NV' }}
                    </span>
                </div>
                <div class="card-body">
                    <div class="rounded-2xl bg-gradient-to-b from-white via-white to-amber-50 px-3 py-5 dark:from-slate-800 dark:via-slate-800 dark:to-slate-900 sm:px-6">
                        @include('rankings.partials.podium', ['items' => $items, 'isAdmin' => $isAdmin, 'champLabel' => $tab['champ']])
                    </div>

            <div class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2 {{ $isAdmin ? 'xl:grid-cols-4' : '' }}">
                @foreach(array_merge([
                    [$key === 'teams' ? 'Đội nhóm tham gia' : 'Nhân sự tham gia', count($items), 'bi-people', 'bg-blue-800'],
                    ['Đứng hạng nhất', $leaders, 'bi-trophy', 'bg-amber-800'],
                ], $isAdmin ? [
                    ['Điểm cao nhất', $topScore !== null ? $fmt($topScore).' '.$items[0]['unit'] : '—', 'bi-star', 'bg-emerald-800'],
                    ['Điểm trung bình', $averageScore !== null ? $fmt($averageScore).' '.$items[0]['unit'] : '—', 'bi-bar-chart', 'bg-indigo-800'],
                ] : []) as [$label, $value, $icon, $background])
                    <div class="{{ $background }} flex items-center gap-3 rounded-xl p-4 text-white shadow-sm">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-white/15 text-lg"><i class="bi {{ $icon }}" aria-hidden="true"></i></span>
                        <div class="min-w-0"><p class="text-xs font-semibold text-white/85">{{ $label }}</p><p class="mt-1 text-xl font-bold tabular-nums">{{ $value }}</p></div>
                    </div>
                @endforeach
            </div>

                    @if ($me)
                        <div class="mt-5 flex items-center gap-3 rounded-lg border border-rank-200 dark:border-rank-800 bg-rank-50 dark:bg-rank-900/20 px-4 py-3">
                            @if ($me['rank'] <= 3)
                                <x-mascot pose="celebrate" class="h-16 w-16" />
                            @else
                                <span class="icon-chip icon-chip-warning" aria-hidden="true"><i class="bi bi-person-check"></i></span>
                            @endif
                            <div class="flex-1 min-w-0">
                                <p class="text-xs font-semibold text-rank-700 dark:text-rank-300">Vị trí của bạn</p>
                                <p class="text-sm font-semibold text-slate-800 dark:text-white tabular-nums">
                                    Hạng {{ $me['rank'] }} / {{ count($items) }}
                                    @if ($me['rank'] <= 3)
                                        <span class="font-normal text-slate-500 dark:text-slate-300">— bạn đang trong top 3</span>
                                    @endif
                                </p>
                            </div>
                            @if (collect(array_slice($items, 3))->contains('id', $myId))
                                <button type="button" class="btn-secondary btn-sm shrink-0" onclick="scrollToMe('{{ $key }}')">
                                    <i class="bi bi-geo-alt"></i> Xem
                                </button>
                            @endif
                        </div>
                    @endif

                    <div class="mt-7 flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-5 dark:border-slate-700">
                        <div><h3 class="text-base font-bold text-slate-900 dark:text-white"><i class="bi bi-list-ol mr-1 text-pcrm-600" aria-hidden="true"></i> Bảng xếp hạng chi tiết</h3><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $filteredItems->count() }} / {{ count($items) }} {{ $key === 'teams' ? 'đội nhóm' : 'nhân sự' }}</p></div>
                        <form method="GET" action="{{ route('rankings.index') }}" class="flex w-full gap-2 sm:w-auto" onsubmit="setTab('{{ $key }}')">
                            <input type="hidden" name="demo" value="{{ $isDemo ? 1 : 0 }}"><input type="hidden" name="eval_month" value="{{ $evalMonth }}"><input type="hidden" name="eval_year" value="{{ $evalYear }}"><input type="hidden" name="eval_year_only" value="{{ $evalYearOnly }}">
                            <label for="ranking-search-{{ $key }}" class="sr-only">Tìm theo tên hoặc đội nhóm</label>
                            <input id="ranking-search-{{ $key }}" type="search" name="search" value="{{ $search }}" placeholder="Tìm tên, đội nhóm..." class="form-input h-9 min-w-0 flex-1 text-sm sm:w-56">
                            <button type="submit" class="btn-secondary h-9" aria-label="Tìm kiếm"><i class="bi bi-search" aria-hidden="true"></i></button>
                            @if($search !== '')<a href="{{ route('rankings.index', ['eval_month' => $evalMonth, 'eval_year' => $evalYear, 'eval_year_only' => $evalYearOnly, 'demo' => $isDemo ? 1 : 0]) }}#{{ $key }}" class="btn-secondary h-9" aria-label="Xóa tìm kiếm"><i class="bi bi-x-lg" aria-hidden="true"></i></a>@endif
                        </form>
                    </div>
                    @include('rankings.partials.list', ['items' => $filteredItems, 'isAdmin' => $isAdmin, 'myId' => $myId, 'panel' => $key, 'emptyText' => $search !== '' ? 'Không tìm thấy kết quả phù hợp' : $tab['empty']])

                    @if ($isAdmin && $key !== 'teams' && count($items))
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-4"><span class="font-semibold text-slate-700 dark:text-slate-200">HS</span> = Hiệu số (điểm thưởng vượt mức tối đa)</p>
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
            document.querySelectorAll('[data-filter-for]').forEach(f => {
                const show = f.dataset.filterFor === tab;
                f.classList.toggle('hidden', !show);
                f.classList.toggle('flex', show);
            });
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
