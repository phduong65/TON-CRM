@extends('layouts.admin')

@section('title', 'Cảnh báo thiếu Check-in / Check-out')
@section('page-title')<span class="sm:hidden">Cảnh báo chấm công</span><span class="hidden sm:inline">Cảnh báo thiếu Check-in / Check-out</span>@endsection
@section('page-subtitle', 'Theo dõi ca làm việc đã kết thúc nhưng nhân viên thiếu lượt chấm công vào hoặc ra')
@section('breadcrumb', 'Ca làm việc & Chấm công')

@section('page-actions')
    <a href="{{ route('operational-schedule.index') }}" class="btn-secondary" aria-label="Lịch vận hành" title="Lịch vận hành">
        <i class="bi bi-calendar2-range" aria-hidden="true"></i>
        <span class="hidden sm:inline">Lịch vận hành</span>
    </a>
    <a href="{{ route('attendance-logs.index') }}" class="btn-primary" aria-label="Báo cáo chấm công" title="Báo cáo chấm công">
        <i class="bi bi-journal-text" aria-hidden="true"></i>
        <span class="hidden sm:inline">Báo cáo chấm công</span>
    </a>
@endsection

@section('content')
    @php
        $statusTabs = [
            'unresolved' => ['Cần xử lý', ($statusCounts['open'] ?? 0) + ($statusCounts['seen'] ?? 0)],
            'open'       => ['Chưa xem', $statusCounts['open'] ?? 0],
            'seen'       => ['Đã xác nhận', $statusCounts['seen'] ?? 0],
            'resolved'   => ['Đã bổ sung log', $statusCounts['resolved'] ?? 0],
            'excused'    => ['Đã miễn', $statusCounts['excused'] ?? 0],
            'all'        => ['Tất cả', $statusCounts->sum()],
        ];
        $tabIcons = ['unresolved' => 'bi-exclamation-circle', 'open' => 'bi-eye-slash', 'seen' => 'bi-eye', 'resolved' => 'bi-check-circle', 'excused' => 'bi-shield-check', 'all' => 'bi-grid'];
        $statusBadge = [
            'open'     => 'badge-warning',
            'seen'     => 'badge-info',
            'resolved' => 'badge-success',
            'excused'  => 'badge-neutral',
        ];
        $tabQuery = fn($key) => array_filter(
            array_merge(request()->except(['status', 'page']), ['status' => $key]),
            fn($v) => $v !== null && $v !== ''
        );
        $activeFilters = array_filter([
            'search'     => request('search') ? 'Tìm: "' . request('search') . '"' : null,
            'branch_id'  => request('branch_id') ? 'Chi nhánh: ' . ($branches->firstWhere('id', request('branch_id'))?->name ?? '—') : null,
            'team_id'    => request('team_id') ? 'Đội: ' . ($teams->firstWhere('id', request('team_id'))?->name ?? '—') : null,
            'alert_type' => request('alert_type') === 'missing_check_in' ? 'Thiếu Check-in' : (request('alert_type') === 'missing_check_out' ? 'Thiếu Check-out' : null),
            'date_from'  => request('date_from') ? 'Từ ' . \Illuminate\Support\Carbon::parse(request('date_from'))->format('d/m/Y') : null,
            'date_to'    => request('date_to') ? 'Đến ' . \Illuminate\Support\Carbon::parse(request('date_to'))->format('d/m/Y') : null,
        ]);
    @endphp

    <div class="mb-5 hidden sm:block">
        <div class="mb-3"><h2 class="text-sm font-bold text-slate-900 dark:text-white">Tổng quan cảnh báo</h2><p class="mt-1 text-xs text-slate-500">Số liệu theo phạm vi quản lý và bộ lọc hiện tại.</p></div>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach([
                ['Cần xử lý', $unresolvedCount, 'bi-exclamation-triangle', 'bg-rose-800', 'Chưa xử lý hoặc đã xác nhận', 'unresolved'],
                ['Chưa xem', $statusCounts['open'] ?? 0, 'bi-eye-slash', 'bg-amber-800', 'Nhân viên chưa xác nhận', 'open'],
                ['Đã bổ sung', $statusCounts['resolved'] ?? 0, 'bi-check-circle', 'bg-emerald-800', 'Đã bổ sung chấm công', 'resolved'],
                ['Đã miễn', $statusCounts['excused'] ?? 0, 'bi-shield-check', 'bg-pcrm-800', 'Cảnh báo đã được miễn', 'excused'],
            ] as [$label, $count, $icon, $background, $description, $cardStatus])
                <a href="{{ route('attendance-alerts.index', $tabQuery($cardStatus)) }}" class="{{ $background }} rounded-xl p-4 text-white shadow-sm transition hover:brightness-110 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pcrm-600" @if($status === $cardStatus) aria-current="page" @endif>
                    <div class="flex items-center justify-between gap-3"><span class="text-sm font-semibold">{{ $label }}</span><span class="grid h-9 w-9 place-items-center rounded-lg bg-white/15"><i class="bi {{ $icon }} text-lg" aria-hidden="true"></i></span></div>
                    <p class="mt-2 text-2xl font-bold tabular-nums">{{ number_format($count) }}</p><p class="mt-1 text-xs text-white/80">{{ $description }}</p>
                </a>
            @endforeach
        </div>
    </div>

    <nav class="mb-4 grid grid-cols-2 gap-2 rounded-xl border border-slate-200 bg-white p-2 shadow-sm dark:border-slate-700 dark:bg-slate-800 sm:flex sm:flex-wrap" aria-label="Lọc theo trạng thái">
            @foreach ($statusTabs as $key => [$label, $count])
                <a href="{{ route('attendance-alerts.index', $tabQuery($key)) }}"
                   class="{{ $status === $key ? 'btn-primary' : 'btn-secondary' }} min-w-0 h-11 justify-center gap-1 whitespace-nowrap px-1.5 text-xs sm:px-4 sm:text-sm" @if ($status === $key) aria-current="page" @endif>
                    <i class="bi {{ $tabIcons[$key] }}" aria-hidden="true"></i> {{ $label }} <span class="rounded-md {{ $status === $key ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-200' }} px-2 py-0.5 text-xs tabular-nums">{{ number_format($count) }}</span>
                </a>
            @endforeach
    </nav>

    <div class="card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-4 dark:border-slate-700"><div><h2 class="text-sm font-bold">Danh sách cảnh báo <span class="ml-1 rounded-md bg-pcrm-50 px-2 py-1 text-xs text-pcrm-700 dark:bg-pcrm-950 dark:text-pcrm-200">{{ number_format($alerts->total()) }}</span></h2><p class="mt-1 text-xs text-slate-500">{{ $statusTabs[$status][0] ?? 'Tất cả' }} · Theo dõi và xử lý lượt chấm công thiếu.</p></div></div>

        <x-table-toolbar :paginator="$alerts" label="cảnh báo" class="attendance-alert-toolbar">
            <x-slot:info>
                @foreach ($activeFilters as $key => $text)
                    <a href="{{ route('attendance-alerts.index', request()->except([$key, 'page'])) }}" class="filter-chip" title="Bỏ bộ lọc này">
                        {{ $text }} <i class="bi bi-x" aria-hidden="true"></i><span class="sr-only">Bỏ bộ lọc</span>
                    </a>
                @endforeach
            </x-slot:info>

            <form action="{{ route('attendance-alerts.index') }}" method="GET" class="relative" role="search">
                @foreach (request()->only(['status', 'branch_id', 'team_id', 'alert_type', 'date_from', 'date_to']) as $k => $v)
                    @if ($v !== null && $v !== '') <input type="hidden" name="{{ $k }}" value="{{ $v }}"> @endif
                @endforeach
                <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-400 pointer-events-none" aria-hidden="true"></i>
                <input type="search" name="search" value="{{ request('search') }}" class="form-input h-9 w-56 pl-8 text-sm"
                       placeholder="Tên hoặc mã nhân viên…" aria-label="Tìm cảnh báo theo nhân viên">
            </form>
            <button type="button" onclick="toggleFilterDrawer(true)" class="btn-secondary relative">
                <i class="bi bi-funnel"></i>
                <span>Bộ lọc</span>
                @if (request()->anyFilled(['branch_id', 'team_id', 'alert_type', 'date_from', 'date_to']))
                    <span class="absolute -top-1 -right-1 w-2.5 h-2.5 bg-pcrm-600 rounded-full" aria-hidden="true"></span>
                @endif
            </button>
            @can('manage-attendance-alerts')
                @if ($unresolvedCount > 0)
                    <button type="button" onclick="openModal('excuseAllModal')" class="btn-primary">
                        <i class="bi bi-check2-all"></i>
                        <span>Miễn tất cả ({{ number_format($unresolvedCount) }})</span>
                    </button>
                @endif
            @endcan
        </x-table-toolbar>

        <div class="card-body p-0">
            <div class="table-container border-0 rounded-none">
                <table id="attendanceAlertsTable" class="table-base min-w-[860px]">
                    <caption class="sr-only">Danh sách cảnh báo thiếu check-in / check-out — {{ $statusTabs[$status][0] ?? 'Tất cả' }}</caption>
                    <thead>
                        <tr>
                            <x-th-sort column="employee" label="Nhân viên" scope="col" data-mcard-title />
                            <x-th-sort column="shift" label="Ca làm việc" scope="col" />
                            <x-th-sort column="alert" label="Cảnh báo" scope="col" />
                            <x-th-sort column="status" label="Trạng thái" scope="col" />
                            <th class="table-th text-right" scope="col">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($alerts as $alert)
                            @php
                                $emp = $alert->employee;
                                $sch = $alert->shiftSchedule;
                                $eff = $sch?->effectiveShift();
                                $timeStr = $eff ? (substr($eff->start_time, 0, 5) . ' – ' . substr($eff->end_time, 0, 5)) : '--:--';
                                $isOpen = in_array($alert->status, ['open', 'seen'], true);
                                $isMissingIn = $alert->alert_type === 'missing_check_in';
                            @endphp
                            <tr class="table-tr-hover align-top">
                                <td class="table-td">
                                    <div class="flex items-center gap-2.5">
                                        <x-employee-avatar :employee="$emp" size="w-8 h-8" />
                                        <div class="min-w-0">
                                            <p class="font-medium text-slate-800 dark:text-slate-100">{{ $emp?->name ?? '—' }}</p>
                                            <p class="text-xs text-slate-400">
                                                {{ $emp?->code }}@if ($emp?->branch) · {{ $emp->branch->name }}@endif @if ($emp?->team) · {{ $emp->team->name }}@endif
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="table-td whitespace-nowrap">
                                    <div>
                                    <p class="text-sm font-medium text-slate-700 dark:text-slate-200">{{ $sch?->work_date?->format('d/m/Y') ?? '—' }}</p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $sch?->shift?->name ?? 'Ca linh hoạt' }}</p>
                                    <p class="text-xs text-slate-400 tabular-nums">{{ $timeStr }}</p>
                                    </div>
                                </td>
                                <td class="table-td">
                                    <div>
                                    <span class="badge {{ $isMissingIn ? 'badge-danger' : 'badge-warning' }}">
                                        <i class="bi {{ $isMissingIn ? 'bi-box-arrow-in-right' : 'bi-box-arrow-right' }}" aria-hidden="true"></i>
                                        {{ $alert->alertTypeLabel() }}
                                    </span>
                                    <p class="text-xs text-slate-400 mt-1">Phát hiện {{ $alert->triggered_at?->format('H:i d/m/Y') }}</p>
                                    </div>
                                </td>
                                <td class="table-td max-w-[240px]">
                                    <div>
                                    <span class="badge {{ $statusBadge[$alert->status] ?? 'badge-neutral' }}">{{ $alert->statusLabel() }}</span>
                                    @if ($alert->status === 'open')
                                        <p class="mt-1 text-xs text-amber-600 dark:text-amber-400"><i class="bi bi-eye-slash" aria-hidden="true"></i> NV chưa xác nhận</p>
                                    @elseif ($alert->seen_at)
                                        <p class="mt-1 text-xs text-blue-600 dark:text-blue-400"><i class="bi bi-check2-circle" aria-hidden="true"></i> NV đã xác nhận lúc {{ $alert->seen_at->format('H:i d/m/Y') }}</p>
                                    @endif
                                    @if ($alert->resolution_note)
                                        <p class="mt-1 text-xs text-slate-600 dark:text-slate-400 break-words" title="{{ $alert->resolution_note }}">{{ \Illuminate\Support\Str::limit($alert->resolution_note, 80) }}</p>
                                    @endif
                                    @if ($alert->resolvedBy)
                                        <p class="text-xs text-slate-400">Bởi: {{ $alert->resolvedBy->name }} ({{ $alert->resolved_at?->format('d/m/Y') }})</p>
                                    @endif
                                    </div>
                                </td>
                                <td class="table-td text-right" data-mcard-role="actions">
                                    <div class="inline-flex flex-wrap items-center justify-end gap-1">
                                        @if ($isOpen)
                                            @can('manage-attendance-alerts')
                                                <button type="button"
                                                    onclick="openExcuseModal({{ $alert->id }}, {{ \Illuminate\Support\Js::from($emp?->name) }}, {{ \Illuminate\Support\Js::from(($sch?->work_date?->format('d/m/Y') ?? '') . ' (' . ($sch?->shift?->name ?? 'Ca linh hoạt') . ')') }}, {{ \Illuminate\Support\Js::from($alert->alertTypeLabel()) }})"
                                                    class="btn-secondary btn-sm" title="Miễn cảnh báo">
                                                    <i class="bi bi-shield-check"></i> Miễn
                                                </button>
                                            @endcan
                                            @can('create-attendance-logs')
                                                <a href="{{ route('attendance-logs.index', ['employee_id' => $emp?->id, 'date_from' => $sch?->work_date?->toDateString(), 'date_to' => $sch?->work_date?->toDateString(), 'view' => 'history']) }}"
                                                    class="btn-primary btn-sm" title="Chuyển tới trang chấm công để bổ sung log">
                                                    <i class="bi bi-plus-circle"></i> Bổ sung log
                                                </a>
                                            @endcan
                                        @else
                                            <span class="text-slate-300 dark:text-slate-600 text-sm">—</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="table-td text-center py-10 text-slate-400">
                                    <i class="bi bi-check2-circle text-3xl mb-2 block text-emerald-500 opacity-70"></i>
                                    <p>Không có cảnh báo chấm công nào phù hợp với bộ lọc.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($alerts->hasPages())
            <div class="card-footer">
                {{ $alerts->links() }}
            </div>
        @endif
    </div>
@endsection

@push('styles')
<style>
    @media (max-width: 639px) {
        .attendance-alert-toolbar .table-toolbar-actions { flex-wrap: wrap; overflow: visible; }
        .attendance-alert-toolbar .table-toolbar-actions > form { flex: 1 0 100%; width: 100% !important; }
        .attendance-alert-toolbar .table-toolbar-actions > form input { width: 100%; }
        .attendance-alert-toolbar .table-toolbar-actions > button { min-height: 2.75rem; }
        #attendanceAlertsTable[data-mcards="ready"] > tbody { gap: .75rem; padding: .75rem; }
        #attendanceAlertsTable[data-mcards="ready"] > tbody > tr:not(:has(> td[data-mcard-role="full"])) {
            padding: .25rem 1rem; border: 1px solid #e2e8f0; border-radius: 1rem;
        }
        #attendanceAlertsTable[data-mcards="ready"] > tbody > tr > td[data-mcard-role="title"] {
            padding: .875rem 0; font-size: .9375rem; line-height: 1.4;
        }
        #attendanceAlertsTable[data-mcards="ready"] > tbody > tr > td[data-mcard-role="field"] {
            display: grid; grid-template-columns: minmax(5.25rem, 36%) minmax(0, 1fr); gap: .5rem; padding: .625rem 0; text-align: left; line-height: 1.45;
        }
        #attendanceAlertsTable[data-mcards="ready"] > tbody > tr > td[data-mcard-role="field"]::before {
            display: block; max-width: none; margin: 0; padding: .125rem 0 0; font-size: .75rem; font-weight: 600;
        }
        #attendanceAlertsTable[data-mcards="ready"] > tbody > tr > td[data-mcard-role="actions"] > div {
            display: flex; width: 100%; gap: .5rem;
        }
        #attendanceAlertsTable[data-mcards="ready"] > tbody > tr > td[data-mcard-role="actions"] :is(a, button) {
            flex: 1 1 0; min-height: 2.75rem; justify-content: center; white-space: nowrap;
        }
    }
</style>
@endpush

@push('modals')
    @include('attendance-alerts.partials.excuse-modal')
    @include('attendance-alerts.partials.excuse-all-modal')

    <!-- Overlay for filter drawer -->
    <div id="filterDrawerOverlay" class="fixed inset-0 bg-black/40 z-40 hidden opacity-0 transition-opacity duration-300 pointer-events-none" onclick="toggleFilterDrawer(false)"></div>

    <!-- Right-Side Filter Drawer -->
    <aside id="filterDrawer" class="fixed inset-y-0 right-0 z-50 w-full max-w-xs sm:max-w-sm bg-white dark:bg-slate-900 border-l border-slate-200 dark:border-slate-800 shadow-2xl transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between flex-shrink-0">
            <h3 class="text-sm font-black text-slate-855 dark:text-slate-100 uppercase tracking-wide flex items-center gap-1.5">
                <i class="bi bi-funnel text-pcrm-600"></i> Bộ lọc tìm kiếm
            </h3>
            <button aria-label="Đóng bộ lọc" type="button" onclick="toggleFilterDrawer(false)" class="w-7 h-7 flex items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-750 transition-colors">
                <i class="bi bi-x-lg text-sm"></i>
            </button>
        </div>
        <form action="{{ route('attendance-alerts.index') }}" method="GET" class="flex-1 flex flex-col overflow-y-auto">
            @if (request()->filled('status'))
                <input type="hidden" name="status" value="{{ request('status') }}">
            @endif
            <div class="p-5 space-y-4 flex-1">
                <div>
                    <label class="block text-xs font-bold text-slate-450 dark:text-slate-500 uppercase tracking-wider mb-2">Tìm kiếm</label>
                    <div class="relative w-full">
                        <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                        <input type="text" name="search" value="{{ request('search') }}"
                               class="form-input pl-8 text-sm w-full" placeholder="Tên hoặc mã nhân viên...">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-450 dark:text-slate-500 uppercase tracking-wider mb-2">Loại cảnh báo</label>
                    <select name="alert_type" class="form-input text-sm w-full">
                        <option value="">Tất cả</option>
                        <option value="missing_check_in" @selected(request('alert_type') === 'missing_check_in')>Thiếu Check-in</option>
                        <option value="missing_check_out" @selected(request('alert_type') === 'missing_check_out')>Thiếu Check-out</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-450 dark:text-slate-500 uppercase tracking-wider mb-2">Chi nhánh</label>
                    <select name="branch_id" class="form-input text-sm w-full">
                        <option value="">Tất cả</option>
                        @foreach ($branches as $b)
                            <option value="{{ $b->id }}" @selected(request('branch_id') == $b->id)>{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-450 dark:text-slate-500 uppercase tracking-wider mb-2">Đội nhóm</label>
                    <select name="team_id" class="form-input text-sm w-full">
                        <option value="">Tất cả</option>
                        @foreach ($teams as $t)
                            <option value="{{ $t->id }}" @selected(request('team_id') == $t->id)>{{ $t->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-450 dark:text-slate-500 uppercase tracking-wider mb-2">Phát hiện từ ngày</label>
                    <input type="date" name="date_from" value="{{ request('date_from') }}" class="form-input text-sm w-full">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-450 dark:text-slate-500 uppercase tracking-wider mb-2">Phát hiện đến ngày</label>
                    <input type="date" name="date_to" value="{{ request('date_to') }}" class="form-input text-sm w-full">
                </div>
            </div>
            <div class="p-5 border-t border-slate-100 dark:border-slate-800/80 flex items-center gap-3 bg-slate-50/50 dark:bg-slate-950/20 flex-shrink-0">
                <button type="button" onclick="resetFilters()" class="btn-secondary flex-1 py-2.5 px-3 text-xs font-bold">Đặt lại</button>
                <button type="submit" class="btn-primary flex-1 py-2.5 px-3 text-xs font-bold">Áp dụng</button>
            </div>
        </form>
    </aside>
@endpush

@push('scripts')
<script>
function openExcuseModal(id, empName, shiftInfo, alertInfo) {
    document.getElementById('excuseEmployeeName').textContent = empName || '—';
    document.getElementById('excuseShiftInfo').textContent = shiftInfo;
    document.getElementById('excuseAlertInfo').textContent = alertInfo;
    document.getElementById('excuseAlertForm').action = '{{ url('/attendance-alerts') }}/' + id + '/excuse';
    openModal('excuseAlertModal');
}

function toggleFilterDrawer(open) {
    const drawer = document.getElementById('filterDrawer');
    const overlay = document.getElementById('filterDrawerOverlay');
    if (open) {
        overlay.classList.remove('hidden');
        overlay.offsetHeight; // trigger reflow
        overlay.classList.add('opacity-100', 'pointer-events-auto');
        drawer.classList.remove('translate-x-full');
    } else {
        overlay.classList.remove('opacity-100', 'pointer-events-auto');
        drawer.classList.add('translate-x-full');
        setTimeout(() => {
            if (drawer.classList.contains('translate-x-full')) {
                overlay.classList.add('hidden');
            }
        }, 300);
    }
}

function resetFilters() {
    toggleFilterDrawer(false);
    window.location.href = "{{ route('attendance-alerts.index') }}";
}
</script>
@endpush
