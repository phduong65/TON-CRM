@extends('layouts.admin')

@section('title', 'Bảng lương')
@section('page-title', 'Bảng lương')
@section('page-subtitle', 'Bảng lương chính thức theo tháng: tính, chốt, duyệt, phát phiếu lương')
@section('breadcrumb', 'Nhân sự / Bảng lương')

@section('page-actions')
@if($canCreate && $creatableBranches->isNotEmpty())
<button type="button" class="btn-primary" onclick="openModal('create-payroll-period')"><i class="bi bi-plus-lg" aria-hidden="true"></i> Tạo bảng lương</button>
@endif
@endsection

@section('content')
@php($badge = ['open' => 'badge-warning', 'locked' => 'badge-info', 'approved' => 'badge-success', 'paid' => 'badge-success'])
@php($money = fn ($v) => number_format((float) $v, 0, ',', '.'))

<section class="mb-5 rounded-2xl bg-pcrm-800 px-5 py-5 text-white sm:px-6" aria-label="Tổng quan bảng lương">
    <div class="flex flex-wrap items-center justify-between gap-4"><div><p class="text-xs font-semibold uppercase tracking-wider text-white/70">Quản lý lương</p><h2 class="mt-1 text-lg font-bold">Bảng lương theo kỳ</h2><p class="mt-1 text-sm text-white/75">Theo dõi tiến độ tính, chốt và duyệt lương của từng chi nhánh.</p></div><div class="flex items-center gap-3 rounded-xl bg-white/10 px-4 py-3"><i class="bi bi-journal-text text-xl" aria-hidden="true"></i><div><p class="text-xl font-bold tabular-nums">{{ number_format($periods->total()) }}</p><p class="text-xs text-white/75">bảng lương phù hợp</p></div></div></div>
</section>

@include('payroll.partials.guide')

<form method="GET" action="{{ route('payroll.index') }}" class="card relative z-10 mb-4 flex flex-wrap items-end gap-3 !overflow-visible p-4 sm:p-5">
    <div class="min-w-48"><label for="pp-branch" class="form-label">Chi nhánh</label>
        <select class="form-input" id="pp-branch" name="branch"><option value="">Tất cả</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branchId === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <div><label for="pp-month" class="form-label">Tháng</label><input type="month" class="form-input" id="pp-month" name="month" value="{{ $month }}"></div>
    <div><label for="pp-status" class="form-label">Trạng thái</label>
        <select class="form-input" id="pp-status" name="status"><option value="">Tất cả</option>@foreach(\App\Models\PayrollPeriod::STATUSES as $k => $label)<option value="{{ $k }}" @selected($status === $k)>{{ $label }}</option>@endforeach</select></div>
    <button class="btn-secondary" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i> Lọc</button>
    @if($branchId || $month || $status)<a href="{{ route('payroll.index') }}" class="btn-ghost">Xóa lọc</a>@endif
</form>

<div class="card overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-4 dark:border-slate-700"><div><h2 class="font-bold text-slate-900 dark:text-white">Danh sách bảng lương</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Chọn một kỳ để xem chi tiết và xử lý.</p></div><span class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-600 dark:bg-slate-700 dark:text-slate-200">{{ number_format($periods->total()) }} kết quả</span></div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[820px] text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900">
                <tr><x-th-sort column="month" label="Tháng" /><x-th-sort column="branch" label="Chi nhánh" /><x-th-sort column="status" label="Trạng thái" /><x-th-sort column="headcount" label="Số nhân viên" class="text-right" /><x-th-sort column="net" label="Thực lĩnh" class="text-right" /><x-th-sort column="total_cost" label="Chi phí công ty" class="text-right" /><th class="px-4 py-2"><span class="sr-only">Thao tác</span></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse($periods as $p)
                <tr class="transition-colors hover:bg-slate-50 dark:hover:bg-slate-700/30">
                    <td class="px-4 py-2 font-medium tabular-nums">{{ $p->periodLabel() }}</td>
                    <td class="px-4 py-2">{{ $p->branch?->name }}</td>
                    <td class="px-4 py-2"><span class="badge {{ $badge[$p->status] ?? 'badge-neutral' }}">{{ $p->statusLabel() }}</span>@if($p->calculated_at === null && $p->isOpen())<span class="ml-1 text-xs text-slate-500">chưa tính</span>@endif @if($p->reopened_count > 0)<span class="ml-1 text-xs text-slate-500">mở lại {{ $p->reopened_count }} lần</span>@endif</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $p->totals['headcount'] ?? '—' }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ isset($p->totals['net']) ? $money($p->totals['net']) : '—' }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ isset($p->totals['total_cost']) ? $money($p->totals['total_cost']) : '—' }}</td>
                    <td class="whitespace-nowrap px-4 py-2 text-right"><a class="btn-secondary" href="{{ route('payroll.show', $p) }}"><i class="bi bi-table" aria-hidden="true"></i> Mở</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-12 text-center text-slate-500"><i class="bi bi-journal-text block text-2xl text-slate-400" aria-hidden="true"></i><p class="mt-2">Chưa có bảng lương nào{{ ($branchId || $month || $status) ? ' khớp bộ lọc' : '' }}.</p></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($periods->hasPages())<div class="border-t border-slate-200 p-3 dark:border-slate-700">{{ $periods->links() }}</div>@endif
</div>

@if($canCreate && $creatableBranches->isNotEmpty())
@include('payroll.partials.create-modal')
@endif
@include('hr.partials.modal-script')
@endsection

@push('scripts')
<script>
(() => {
    document.querySelectorAll('#pp-branch, #pp-status, #create-payroll-period-branch').forEach(select => {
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
        const label = document.querySelector('label[for="' + select.id + '"]');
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
