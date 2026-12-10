@extends('layouts.admin')

@section('title', 'Sơ đồ tổ chức')
@section('page-title', 'Sơ đồ tổ chức')
@section('breadcrumb', 'Nhân sự')

@section('page-subtitle')
    Cơ cấu phòng ban, nhân sự đang làm việc và định biên theo chi nhánh
@endsection

@section('page-actions')
    <button type="button" onclick="window.print()" class="btn-secondary print:hidden">
        <i class="bi bi-printer" aria-hidden="true"></i><span>In sơ đồ</span>
    </button>
    @can('create-teams')
    <button type="button" onclick="openModal('createTeamModal')" class="btn-primary print:hidden">
        <i class="bi bi-plus-lg" aria-hidden="true"></i><span>Thêm phòng ban</span>
    </button>
    @endcan
@endsection

@push('styles')
<style>
.orgtree { --orgline: #cbd5e1; }
.dark .orgtree { --orgline: #475569; }
.orgtree ul { display: flex; justify-content: center; padding: 20px 0 0; margin: 0; position: relative; }
.orgtree li { list-style: none; position: relative; padding: 20px 8px 0; display: flex; flex-direction: column; align-items: center; }
.orgtree li::before, .orgtree li::after { content: ''; position: absolute; top: 0; right: 50%; width: 50%; height: 20px; border-top: 2px solid var(--orgline); }
.orgtree li::after { right: auto; left: 50%; border-left: 2px solid var(--orgline); }
.orgtree li:only-child::before, .orgtree li:only-child::after { display: none; }
.orgtree li:only-child { padding-top: 0; }
.orgtree li:first-child::before, .orgtree li:last-child::after { border: 0 none; }
.orgtree li:last-child::before { border-right: 2px solid var(--orgline); border-radius: 0 6px 0 0; }
.orgtree li:first-child::after { border-radius: 6px 0 0 0; }
.orgtree ul ul::before { content: ''; position: absolute; top: 0; left: 50%; border-left: 2px solid var(--orgline); height: 20px; }
.orgtree > div > ul { padding-top: 0; }
.orgtree > div > ul > li { padding-top: 0; }
.orgtree > div > ul > li::before, .orgtree > div > ul > li::after { display: none; }
.orgtree ul.orgtree-members { display: block; padding: 0; }
.orgtree ul.orgtree-members::before { display: none; }
.orgtree ul.orgtree-members > li { display: flex; flex-direction: row; padding: 0; align-items: center; }
.orgtree ul.orgtree-members > li::before, .orgtree ul.orgtree-members > li::after { display: none; }
.orgtree-card { width: 19rem; }
.orgtree ul.orgtree-members { padding-top: .75rem; }
@media print {
    aside, header, .pcrm-page-actions, .skip-link, #org-chart-filters { display: none !important; }
    body > div.flex { display: block !important; height: auto !important; }
    .overflow-y-auto { overflow: visible !important; }
    #main-content { padding: 0 !important; }
}
</style>
@endpush

@section('content')
    @php
        $viewTabs = ['tree' => ['Sơ đồ cây', 'bi-diagram-3'], 'table' => ['Dạng bảng', 'bi-table'], 'positions' => ['Theo vị trí', 'bi-person-badge']];
        $query = fn (array $extra = []) => array_filter(array_merge(request()->only(['branch_id', 'show_inactive']), ['view' => $view], $extra), fn ($v) => $v !== null && $v !== '');
    @endphp

    <div class="mb-5 overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900 print:hidden" id="org-chart-filters">
        <div class="flex items-center gap-3 border-b border-slate-100 px-5 py-4 dark:border-slate-700 sm:px-6"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-slate-800 dark:text-pcrm-200"><i class="bi bi-diagram-3" aria-hidden="true"></i></span><div><h2 class="font-bold text-slate-900 dark:text-white">Cơ cấu tổ chức</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Chọn chế độ xem và chi nhánh để theo dõi nhân sự, định biên.</p></div></div>
        <div class="p-4 sm:p-5">
        <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
            <div>
            <p class="mb-2 text-xs font-semibold text-slate-500 dark:text-slate-400">Chế độ xem</p>
            <div class="inline-flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-800" role="tablist" aria-label="Chế độ xem">
                @foreach($viewTabs as $key => $tab)
                    <a href="{{ route('org-chart.index', $query(['view' => $key])) }}" role="tab" aria-selected="{{ $view === $key ? 'true' : 'false' }}"
                       class="inline-flex h-10 items-center gap-2 rounded-lg px-4 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 {{ $view === $key ? 'bg-pcrm-800 text-white shadow-sm' : 'text-slate-600 hover:bg-white hover:text-pcrm-700 dark:text-slate-300 dark:hover:bg-slate-700' }}">
                        <i class="bi {{ $tab[1] }}" aria-hidden="true"></i>{{ $tab[0] }}
                    </a>
                @endforeach
            </div>
            </div>
            <form method="GET" action="{{ route('org-chart.index') }}" class="flex flex-wrap items-end gap-2">
                <input type="hidden" name="view" value="{{ $view }}">
                <div>
                    <label for="orgBranch" class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Chi nhánh</label>
                    <select id="orgBranch" name="branch_id" class="form-input h-9 text-sm" onchange="this.form.submit()">
                        <option value="">Tất cả chi nhánh</option>
                        @foreach($branchOptions as $b)
                            <option value="{{ $b->id }}" @selected($branchId === $b->id)>{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <label class="flex min-h-10 cursor-pointer items-center gap-2 rounded-lg px-2 text-sm text-slate-700 dark:text-slate-300">
                    <input type="checkbox" name="show_inactive" value="1" @checked($showInactive) onchange="this.form.submit()"
                           class="rounded border-slate-300 dark:border-slate-600 text-pcrm-600">
                    Hiện nhân sự đã nghỉ
                </label>
            </form>
        </div>
        </div>
    </div>

    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-5" id="org-chart-stats">
        @foreach([
            ['Bộ phận', $chart['total_teams'], 'bi-diagram-3', 'bg-pcrm-800', 'Phòng ban trong phạm vi'],
            ['Người đang làm', $chart['total_active'], 'bi-people', 'bg-emerald-800', 'Nhân sự hiện tại'],
            ['Định biên', $chart['total_quota'] ?: '—', 'bi-person-bounding-box', 'bg-slate-800', 'Tổng chỉ tiêu nhân sự'],
            ['Vị trí còn trống', $chart['total_vacancies'], 'bi-person-plus', 'bg-amber-800', 'So với định biên'],
            ['Thiếu người phụ trách', $chart['no_leader_count'], 'bi-person-exclamation', 'bg-rose-800', 'Phòng ban cần rà soát'],
        ] as [$label, $value, $icon, $color, $caption])
        <div class="rounded-2xl {{ $color }} p-4 text-white"><div class="flex items-center justify-between gap-2"><p class="text-xs font-semibold text-white/90">{{ $label }}</p><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white/15"><i class="bi {{ $icon }}" aria-hidden="true"></i></span></div><p class="mt-2 text-2xl font-bold tabular-nums">{{ $value }}</p><p class="mt-1 text-xs text-white/70">{{ $caption }}</p></div>
        @endforeach
    </div>
    @if($chart['over_count'] > 0)
        <p class="mb-5 rounded-xl border border-rose-100 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300"><i class="bi bi-exclamation-triangle mr-1" aria-hidden="true"></i> {{ $chart['over_count'] }} phòng ban vượt định biên</p>
    @endif

    @forelse($chart['branches'] as $branch)
        <section class="mb-5 overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900" aria-labelledby="branch-{{ $branch['id'] }}">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-slate-700 sm:px-6">
                <div class="flex items-center gap-3"><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-pcrm-700 dark:bg-blue-950 dark:text-blue-300"><i class="bi bi-building" aria-hidden="true"></i></span><div><p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Chi nhánh</p><h2 id="branch-{{ $branch['id'] }}" class="mt-0.5 font-bold text-slate-900 dark:text-white">{{ $branch['name'] }}</h2></div></div>
                <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                    {{ $branch['total_active'] }} nhân sự đang làm
                    @if($branch['quota_sum'] > 0) · định biên {{ $branch['quota_sum'] }} @endif
                </span>
            </div>
            <div class="p-4 sm:p-5">
                @if($view === 'table')
                    @include('org-chart.partials.table-view', ['branch' => $branch])
                @elseif($view === 'positions')
                    @include('org-chart.partials.positions-view', ['branchName' => $branch['name']])
                @else
                    @if(count($branch['teams']) || count($branch['unassigned']))
                        <div class="mb-3 flex items-center justify-between gap-2 text-xs text-slate-500 dark:text-slate-400"><span>Cơ cấu phòng ban và nhân sự trực thuộc</span><span><i class="bi bi-arrows-move" aria-hidden="true"></i> Cuộn ngang để xem sơ đồ</span></div>
                        <div class="orgtree overflow-x-auto rounded-xl border border-slate-100 bg-slate-50/80 p-4 dark:border-slate-800 dark:bg-slate-950/40" aria-label="Sơ đồ cây {{ $branch['name'] }}" tabindex="0">
                            <div class="mx-auto flex w-max min-w-full items-start justify-center gap-4">
                                @foreach($branch['teams'] as $node)
                                    <ul>@include('org-chart.partials.tree-card', ['node' => $node])</ul>
                                @endforeach
                            </div>
                        </div>
                        @if(count($branch['unassigned']))
                            <div class="mt-4 rounded-lg border border-dashed border-slate-300 dark:border-slate-600 p-3">
                                <p class="text-sm font-medium text-slate-600 dark:text-slate-300 mb-2">Chưa phân đội ({{ $branch['unassigned_active'] }})</p>
                                <div class="flex flex-wrap gap-2">
                                    @foreach($branch['unassigned'] as $p)
                                        @include('org-chart.partials.person-chip', ['p' => $p])
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @else
                        <x-empty-state compact title="Chưa có phòng ban nào trong chi nhánh này" />
                    @endif
                @endif
            </div>
        </section>
    @empty
        <div class="card p-8 text-center text-slate-400">
            <i class="bi bi-diagram-2 text-3xl block mb-2 opacity-40" aria-hidden="true"></i>
            Không có chi nhánh nào trong phạm vi của bạn.
        </div>
    @endforelse
@endsection

@push('modals')
    @can('edit-headcount')
        @include('org-chart.partials.headcount-modal')
    @endcan
    @can('create-teams')
        @include('teams.partials.create-modal')
    @endcan
    @can('create-employees')
        @include('employees.partials.form-modal', ['employee' => new \App\Models\Employee(['is_active' => true]), 'modalId' => 'createOrgEmployeeModal', 'modalTitle' => 'Thêm nhân viên mới', 'branches' => $employeeBranches, 'teams' => $employeeTeams, 'positions' => $employeePositions])
    @endcan
@endpush

@push('scripts')
<script>
function openOrgEmployeeModal(branchId, teamId) {
    const branch = document.getElementById('createOrgEmployeeModal-branch_id');
    const team = document.getElementById('createOrgEmployeeModal-team_id');
    if (!branch || !team) return;
    branch.value = String(branchId);
    team.value = String(teamId);
    openModal('createOrgEmployeeModal');
}
function openHeadcountModal(btn) {
    const form = document.getElementById('headcountForm');
    form.action = btn.dataset.action;
    form.querySelector('[name=_action]').value = btn.dataset.action;
    form.querySelector('[name=_team_name]').value = btn.dataset.name;
    document.getElementById('headcountTeamName').textContent = btn.dataset.name;
    document.getElementById('headcountQuota').value = btn.dataset.quota;
    openModal('headcountModal');
}
function filterTeamParents(selectId, branchId, excludeId) {
    const select = document.getElementById(selectId);
    if (!select) return;
    Array.from(select.options).forEach(function (opt) {
        if (!opt.value) return;
        const hide = String(opt.dataset.branch) !== String(branchId) || (excludeId && String(opt.value) === String(excludeId));
        opt.hidden = hide;
        opt.disabled = hide;
        if (hide && opt.selected) select.value = '';
    });
}
@if($errors->any() && old('_modal'))
document.addEventListener('DOMContentLoaded', function () {
    @if(old('_modal') === 'headcountModal')
    openHeadcountModal({dataset: {action: '{{ old('_action') }}', name: '{{ addslashes((string) old('_team_name')) }}', quota: '{{ old('headcount_quota') }}'}});
    @else
    openModal('{{ old('_modal') }}');
    @endif
});
@endif
</script>
@endpush
