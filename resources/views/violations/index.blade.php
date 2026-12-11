@extends('layouts.admin')

@section('title', 'Danh sách vi phạm')
@section('page-title', 'Vi phạm')
@section('breadcrumb', 'Kỷ luật / Vi phạm')

@section('page-subtitle')
    Danh sách lỗi vi phạm theo từng quy chế
@endsection

@section('page-actions')
    @can('create-violations')
    <button onclick="openModal('createViolationModal')" class="btn-primary">
        <i class="bi bi-plus-lg"></i>
        <span>Thêm vi phạm</span>
    </button>
    @endcan
@endsection

@section('content')
    <section class="mb-4 grid gap-3 sm:grid-cols-3" aria-label="Tổng quan danh mục vi phạm">
        <div class="rounded-xl bg-pcrm-800 p-3 text-white"><div class="flex items-start justify-between gap-3"><span class="text-[13px] font-semibold">Danh mục vi phạm</span><span class="grid h-9 w-9 place-items-center rounded-lg bg-white/15"><i class="bi bi-list-check" aria-hidden="true"></i></span></div><p class="mt-2 text-xl font-bold tabular-nums">{{ number_format($violations->total()) }}</p><p class="mt-1 text-xs text-white/80">{{ $vFilterActive ? 'Kết quả theo bộ lọc' : 'Vi phạm trong danh mục' }}</p></div>
        <div class="rounded-xl bg-emerald-800 p-3 text-white"><div class="flex items-start justify-between gap-3"><span class="text-[13px] font-semibold">Quy chế</span><span class="grid h-9 w-9 place-items-center rounded-lg bg-white/15"><i class="bi bi-journal-text" aria-hidden="true"></i></span></div><p class="mt-2 text-xl font-bold tabular-nums">{{ number_format($regulations->count()) }}</p><p class="mt-1 text-xs text-white/80">Quy chế có thể lựa chọn</p></div>
        <div class="rounded-xl bg-indigo-800 p-3 text-white"><div class="flex items-start justify-between gap-3"><span class="text-[13px] font-semibold">Bộ lọc</span><span class="grid h-9 w-9 place-items-center rounded-lg bg-white/15"><i class="bi bi-funnel" aria-hidden="true"></i></span></div><p class="mt-2 text-xl font-bold">{{ $vFilterActive ? 'Đang áp dụng' : 'Tất cả' }}</p><p class="mt-1 text-xs text-white/80">Tìm theo quy chế và hình thức</p></div>
    </section>

    {{-- Filter bar --}}
    <details class="card relative z-20 mb-4 !overflow-visible">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-slate-900 dark:text-white"><span class="flex items-center gap-2"><i class="bi bi-sliders text-pcrm-700" aria-hidden="true"></i> Tìm kiếm và lọc @if($vFilterActive)<span class="badge badge-info">Đang áp dụng</span>@endif</span><i class="bi bi-chevron-down text-slate-500" aria-hidden="true"></i></summary>
        <div class="border-t border-slate-100 px-4 py-3 dark:border-slate-700">
            <form action="{{ route('violations.index') }}" method="GET">
                <div class="flex flex-wrap gap-2 items-end">
                    <div class="relative flex-1 basis-full sm:basis-0 min-w-[180px]">
                        <i class="bi bi-search absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                        <input type="text" name="search" value="{{ request('search') }}"
                               class="form-input pl-7 h-9 text-sm w-full" placeholder="Tên vi phạm...">
                    </div>
                    <div class="flex flex-wrap gap-2 items-end flex-1 sm:flex-none">
                        <div class="w-[calc(50%-0.25rem)] sm:w-40">
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Quy chế</label>
                            <select data-violation-dropdown name="regulation_id" class="form-input h-9 text-sm w-full">
                                <option value="">Tất cả</option>
                                @foreach($regulations as $reg)
                                    <option value="{{ $reg->id }}" @selected(request('regulation_id') == $reg->id)>{{ $reg->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="w-[calc(50%-0.25rem)] sm:w-36">
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Hình thức</label>
                            <select data-violation-dropdown name="penalty_type" class="form-input h-9 text-sm w-full">
                                <option value="">Tất cả</option>
                                <option value="points" @selected(request('penalty_type') === 'points')>Trừ điểm</option>
                                <option value="money"  @selected(request('penalty_type') === 'money')>Phạt tiền</option>
                                <option value="both"   @selected(request('penalty_type') === 'both')>Cả hai</option>
                            </select>
                        </div>
                        <div class="w-[calc(50%-0.25rem)] sm:w-36">
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Mức độ vi phạm</label>
                            <select data-violation-dropdown name="severity" class="form-input h-9 text-sm w-full">
                                <option value="">Tất cả</option>
                                <option value="low"      @selected(request('severity') === 'low')>Nhẹ</option>
                                <option value="medium"   @selected(request('severity') === 'medium')>Trung bình</option>
                                <option value="high"     @selected(request('severity') === 'high')>Nặng</option>
                                <option value="critical" @selected(request('severity') === 'critical')>Nghiêm trọng</option>
                                <option value="extreme"  @selected(request('severity') === 'extreme')>Đặc biệt nghiêm trọng</option>
                            </select>
                        </div>
                        <div class="w-[calc(50%-0.25rem)] sm:w-32">
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Trạng thái</label>
                            <select data-violation-dropdown name="status" class="form-input h-9 text-sm w-full">
                                <option value="">Tất cả</option>
                                <option value="1" @selected(request('status') === '1')>Hoạt động</option>
                                <option value="0" @selected(request('status') === '0')>Ngừng HĐ</option>
                            </select>
                        </div>
                        <button type="submit" class="btn-primary h-9 px-4 text-sm gap-1.5 shrink-0">
                            <i class="bi bi-funnel text-xs"></i> Lọc
                        </button>
                        @if($vFilterActive)
                        <a aria-label="Xóa bộ lọc" href="{{ route('violations.index') }}" class="btn-secondary h-9 px-3 text-sm inline-flex items-center gap-1 shrink-0"><i class="bi bi-x text-sm"></i></a>
                        @endif
                        <span class="text-xs text-slate-400 dark:text-slate-500 ml-auto shrink-0 pb-2">{{ $violations->total() }} kết quả</span>
                    </div>
                </div>
            </form>
        </div>
    </details>

    <div class="card">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-700"><div class="flex items-center gap-3"><span class="grid h-10 w-10 place-items-center rounded-xl bg-pcrm-50 text-pcrm-700"><i class="bi bi-shield-exclamation" aria-hidden="true"></i></span><div><h2 class="text-sm font-bold text-slate-900 dark:text-white">Danh sách vi phạm</h2><p class="mt-1 text-xs text-slate-500">Theo dõi mức độ và hình thức xử phạt theo quy chế.</p></div></div><span class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-600 dark:bg-slate-700 dark:text-slate-200">{{ number_format($violations->total()) }} kết quả</span></div>
        <div class="card-body p-0">
            <div class="table-container border-0 rounded-none">
                <table class="table-base min-w-[900px] text-[13px]">
                    <thead>
                        <tr>
                            <x-th-sort column="name" label="Tên vi phạm" />
                            <x-th-sort column="regulation" label="Quy chế" />
                            <x-th-sort column="severity" label="Mức độ" />
                            <x-th-sort column="penalty_type" label="Hình thức phạt" />
                            <x-th-sort column="points" label="Trừ điểm" class="text-right" />
                            <x-th-sort column="money" label="Phạt tiền" class="text-right" />
                            <x-th-sort column="status" label="Trạng thái" class="text-center" />
                            @canany(['edit-violations', 'delete-violations'])
                            <th class="table-th text-center">Thao tác</th>
                            @endcanany
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($violations as $v)
                        <tr class="table-tr-hover">
                            <td class="table-td font-medium">{{ $v->name }}@if($v->is_system) <span class="badge-neutral ml-1">Hệ thống</span>@endif</td>
                            <td class="table-td text-sm">{{ $v->regulation->name ?? '—' }}</td>
                            <td class="table-td">
                                @php
                                    $sev = $v->severity ?? 'medium';
                                    $sc = ['low' => 'badge-info', 'medium' => 'badge-warning', 'high' => 'badge-danger', 'critical' => 'badge-danger', 'extreme' => 'badge-danger'];
                                    $sl = ['low' => 'Nhẹ', 'medium' => 'Trung bình', 'high' => 'Nặng', 'critical' => 'Nghiêm trọng', 'extreme' => 'Đặc biệt NT'];
                                @endphp
                                <span class="{{ $sc[$sev] ?? 'badge-neutral' }}">{{ $sl[$sev] ?? $sev }}</span>
                            </td>
                            <td class="table-td">
                                @php
                                    $pt = $v->penalty_type ?? 'points';
                                    $ptMap = ['points' => ['badge-info', 'Trừ điểm'], 'money' => ['badge-warning', 'Phạt tiền'], 'both' => ['badge-danger', 'Cả hai']];
                                    [$ptCls, $ptLbl] = $ptMap[$pt] ?? ['badge-neutral', $pt];
                                @endphp
                                <span class="{{ $ptCls }}">{{ $ptLbl }}</span>
                            </td>
                            <td class="table-td text-right font-semibold">
                                @if(in_array($v->penalty_type, ['points', 'both']) && $v->points_deducted > 0)
                                    <span class="text-red-600 dark:text-red-400">-{{ $v->points_deducted }} đ</span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="table-td text-right font-semibold">
                                @if(in_array($v->penalty_type, ['money', 'both']) && $v->money_deducted > 0)
                                    <span class="text-amber-600 dark:text-amber-400">{{ number_format($v->money_deducted, 0, ',', '.') }}₫</span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="table-td text-center">
                                @if($v->is_active)
                                    <span class="badge-success">Hoạt động</span>
                                @else
                                    <span class="badge-neutral">Ngừng</span>
                                @endif
                            </td>
                            @canany(['edit-violations', 'delete-violations'])
                            <td class="table-td text-center">
                                @if($v->is_system)
                                <span class="text-xs text-slate-400" title="Vi phạm hệ thống của tích hợp đánh giá khách">Khoá</span>
                                @else
                                <div class="flex items-center justify-center gap-1">
                                    @can('edit-violations')
                                    <button onclick='openEditViolationModal({{ json_encode([
                                        "id"             => $v->id,
                                        "name"           => $v->name,
                                        "description"    => $v->description,
                                        "severity"       => $v->severity,
                                        "regulation_id"  => $v->regulation_id,
                                        "penalty_type"   => $v->penalty_type,
                                        "points_deducted"=> $v->points_deducted,
                                        "money_deducted" => (float) $v->money_deducted,
                                        "is_active"      => (bool) $v->is_active,
                                    ]) }})'
                                            class="btn-primary btn-sm" title="Sửa" aria-label="Sửa vi phạm">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    @endcan
                                    @can('delete-violations')
                                    <button onclick="openDeleteViolationModal({{ $v->id }}, '{{ addslashes($v->name) }}')"
                                            class="btn-danger btn-sm" title="Vô hiệu hóa" aria-label="Vô hiệu hóa vi phạm">
                                        <i class="bi bi-slash-circle"></i>
                                    </button>
                                    @endcan
                                </div>
                                @endif
                            </td>
                            @endcanany
                        </tr>
                        @empty
                        <tr>
                            <td colspan="8" class="table-td text-center py-8 text-slate-400">
                                <i class="bi bi-exclamation-circle text-3xl mb-2 block opacity-40"></i>
                                <p>{{ $vFilterActive ? 'Không tìm thấy vi phạm phù hợp với bộ lọc.' : 'Chưa có lỗi vi phạm nào trong danh mục.' }}</p>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($violations->hasPages())
        <div class="card-footer">
            {{ $violations->links() }}
        </div>
        @endif
    </div>

    <x-bulk-delete module="violations" />
@endsection

@push('modals')
    @include('violations.partials.create-modal')
    @include('violations.partials.edit-modal')
    @include('violations.partials.delete-modal')
@endpush

@push('scripts')
<script>
var VIOLATION_SEVERITY_POINTS = { low: 1, medium: 2, high: 3, critical: 5, extreme: 10 };

function setViolationSeverity(severity, prefix) {
    var pts = VIOLATION_SEVERITY_POINTS[severity] || 0;

    // Update hidden input
    var hiddenInput = document.getElementById(prefix + 'ViolationSeverityInput');
    if (hiddenInput) hiddenInput.value = severity;

    // Update points field
    var ptsInput = document.getElementById(prefix + 'ViolationPointsVal');
    if (ptsInput) ptsInput.value = pts;

    // Update button active states
    document.querySelectorAll('.viol-sev-btn-' + prefix).forEach(function (btn) {
        var isActive = btn.dataset.severity === severity;
        btn.classList.toggle('ring-2',        isActive);
        btn.classList.toggle('ring-offset-1', isActive);
        btn.classList.toggle('ring-pcrm-500', isActive);
        btn.classList.toggle('dark:ring-offset-slate-800', isActive);
        btn.classList.toggle('scale-105',     isActive);
        btn.style.fontWeight = isActive ? '700' : '';
    });
}

function toggleViolationPenaltyFields(penaltyType, prefix) {
    var pointsEl = document.getElementById(prefix + 'ViolationPoints');
    var moneyEl  = document.getElementById(prefix + 'ViolationMoney');
    if (!pointsEl || !moneyEl) return;
    pointsEl.classList.toggle('hidden', penaltyType === 'money');
    moneyEl.classList.toggle('hidden', penaltyType === 'points');
}

function openEditViolationModal(data) {
    document.getElementById('editViolationId').value             = data.id;
    document.getElementById('editViolationName').value           = data.name             ?? '';
    document.getElementById('editViolationDesc').value           = data.description      ?? '';
    document.getElementById('editViolationRegulation').value     = data.regulation_id    ?? '';
    document.getElementById('editViolationPenaltyType').value    = data.penalty_type     ?? 'points';
    document.getElementById('editViolationMoneyVal').value       = data.money_deducted   ?? 0;
    document.getElementById('editViolationActive').checked       = !!data.is_active;
    document.getElementById('editViolationForm').action          = '/violations/' + data.id;
    setViolationSeverity(data.severity ?? 'medium', 'edit');
    document.getElementById('editViolationPointsVal').value = data.points_deducted ?? 0;
    toggleViolationPenaltyFields(data.penalty_type ?? 'points', 'edit');
    document.getElementById('editViolationRegulation').dispatchEvent(new Event('change'));
    document.getElementById('editViolationPenaltyType').dispatchEvent(new Event('change'));
    openModal('editViolationModal');
}

function openDeleteViolationModal(id, name) {
    document.getElementById('deleteViolationName').textContent = name;
    document.getElementById('deleteViolationForm').action = '/violations/' + id;
    openModal('deleteViolationModal');
}

@if($errors->any() && old('_modal'))
document.addEventListener('DOMContentLoaded', function() {
    @if(old('_modal') === 'editViolationModal')
    openEditViolationModal({
        id:              '{{ old("_edit_id") }}',
        name:            '{{ old("name") }}',
        description:     '{{ old("description") }}',
        severity:        '{{ old("severity", "medium") }}',
        regulation_id:   '{{ old("regulation_id") }}',
        penalty_type:    '{{ old("penalty_type", "points") }}',
        points_deducted: '{{ old("points_deducted", 0) }}',
        money_deducted:  '{{ old("money_deducted", 0) }}',
        is_active:       {{ old('is_active') ? 'true' : 'false' }},
    });
    @else
    openModal('{{ old("_modal") }}');
    @endif
});
@endif
</script>
@endpush

@push('scripts')
<script>
(() => {
    document.querySelectorAll('[data-violation-dropdown]').forEach((select, index) => {
        if (!select.id) select.id = 'violation-select-' + index;
        const wrapper = document.createElement('div');
        wrapper.className = 'relative';
        select.parentNode.insertBefore(wrapper, select);
        wrapper.appendChild(select);
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'form-input flex w-full items-center justify-between gap-3 text-left';
        trigger.id = select.id + '-dropdown-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        const label = document.querySelector('label[for="' + select.id + '"]') || select.parentElement.querySelector('label');
        if (label) label.htmlFor = trigger.id;
        const text = document.createElement('span');
        text.className = 'truncate';
        const arrow = document.createElement('i');
        arrow.className = 'bi bi-chevron-down shrink-0 text-slate-500';
        arrow.setAttribute('aria-hidden', 'true');
        trigger.append(text, arrow);
        const menu = document.createElement('div');
        menu.className = 'absolute left-0 top-full z-30 mt-2 hidden max-h-64 w-full min-w-48 overflow-y-auto rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg dark:border-slate-700 dark:bg-slate-800';
        menu.setAttribute('role', 'listbox');
        menu.setAttribute('aria-label', label ? label.textContent.trim() : 'Chọn');
        select.classList.add('hidden');
        wrapper.append(trigger, menu);
        const close = () => { menu.classList.add('hidden'); trigger.setAttribute('aria-expanded', 'false'); };
        const render = () => {
            text.textContent = select.selectedOptions[0]?.textContent || 'Chọn';
            trigger.disabled = select.disabled;
            menu.replaceChildren();
            Array.from(select.options).forEach(option => {
                const item = document.createElement('button');
                item.type = 'button';
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', String(option.selected));
                item.disabled = option.disabled;
                item.className = 'flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-left text-[13px] hover:bg-slate-100 focus:bg-slate-100 focus:outline-none dark:hover:bg-slate-700 ' + (option.selected ? 'bg-pcrm-50 font-semibold text-pcrm-800 dark:bg-slate-700 dark:text-white' : 'text-slate-700 dark:text-slate-200');
                const name = document.createElement('span'); name.textContent = option.textContent;
                item.appendChild(name);
                if (option.selected) { const check = document.createElement('i'); check.className = 'bi bi-check-lg text-pcrm-700'; check.setAttribute('aria-hidden', 'true'); item.appendChild(check); }
                item.addEventListener('click', () => { select.value = option.value; select.dispatchEvent(new Event('change', { bubbles: true })); close(); trigger.focus(); });
                menu.appendChild(item);
            });
        };
        select.addEventListener('change', render);
        select.addEventListener('invalid', event => { event.preventDefault(); menu.classList.remove('hidden'); trigger.setAttribute('aria-expanded', 'true'); trigger.focus(); });
        trigger.addEventListener('click', () => { const open = !menu.classList.toggle('hidden'); trigger.setAttribute('aria-expanded', String(open)); });
        wrapper.addEventListener('keydown', event => { if (event.key === 'Escape') { close(); trigger.focus(); } });
        document.addEventListener('click', event => { if (!wrapper.contains(event.target)) close(); });
        render();
    });
})();
</script>
@endpush
