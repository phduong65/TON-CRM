@extends('layouts.admin')

@section('title', 'Quy chế xử phạt')
@section('page-title', 'Quy chế')
@section('breadcrumb', 'Kỷ luật / Quy chế')

@section('page-subtitle')
    Danh mục nhóm quy chế — phân loại các lỗi vi phạm
@endsection

@section('page-actions')
    @can('create-regulations')
    <button onclick="openModal('createRegulationModal')" class="btn-primary">
        <i class="bi bi-plus-lg"></i>
        <span>Thêm quy chế</span>
    </button>
    @endcan
@endsection

@section('content')
    <section class="mb-4 grid gap-3 sm:grid-cols-3" aria-label="Tổng quan quy chế">
        <div class="rounded-xl bg-pcrm-800 p-3 text-white"><div class="flex justify-between gap-3"><span class="text-[13px] font-semibold">Quy chế</span><i class="bi bi-journal-text" aria-hidden="true"></i></div><p class="mt-2 text-xl font-bold tabular-nums">{{ number_format($regulations->total()) }}</p><p class="mt-1 text-xs text-white/80">{{ $regFilterActive ? 'Kết quả theo bộ lọc' : 'Quy chế hiện có' }}</p></div>
        <div class="rounded-xl bg-emerald-800 p-3 text-white"><div class="flex justify-between gap-3"><span class="text-[13px] font-semibold">Đang hoạt động</span><i class="bi bi-check-circle" aria-hidden="true"></i></div><p class="mt-2 text-xl font-bold tabular-nums">{{ number_format($activeCount) }}</p><p class="mt-1 text-xs text-white/80">Trong kết quả hiện tại</p></div>
        <div class="rounded-xl bg-indigo-800 p-3 text-white"><div class="flex justify-between gap-3"><span class="text-[13px] font-semibold">Bộ lọc</span><i class="bi bi-funnel" aria-hidden="true"></i></div><p class="mt-2 text-xl font-bold">{{ $regFilterActive ? 'Đang áp dụng' : 'Tất cả' }}</p><p class="mt-1 text-xs text-white/80">Tìm theo tên và trạng thái</p></div>
    </section>
    <details class="card relative z-20 mb-4 !overflow-visible">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-slate-900 dark:text-white"><span class="flex items-center gap-2"><i class="bi bi-sliders text-pcrm-700" aria-hidden="true"></i> Tìm kiếm và lọc @if($regFilterActive)<span class="badge badge-info">Đang áp dụng</span>@endif</span><i class="bi bi-chevron-down text-slate-500" aria-hidden="true"></i></summary>
        <div class="border-t border-slate-100 px-4 py-3 dark:border-slate-700">
            <form action="{{ route('regulations.index') }}" method="GET"
                  class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-end">
                <div class="relative min-w-0 sm:flex-1 sm:max-w-xs">
                    <i class="bi bi-search absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                    <input type="text" name="search" value="{{ request('search') }}"
                           class="form-input pl-7 h-9 text-sm w-full" placeholder="Tên quy chế...">
                </div>
                <div class="grid grid-cols-2 gap-2 sm:contents">
                    <div>
                        <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Trạng thái</label>
                        <select data-regulation-dropdown name="status" class="form-input h-9 text-sm w-full">
                            <option value="">Tất cả</option>
                            <option value="1" @selected(request('status') === '1')>Hiệu lực</option>
                            <option value="0" @selected(request('status') === '0')>Tạm ngưng</option>
                        </select>
                    </div>
                    <div class="flex gap-2 items-end sm:hidden">
                        <button type="submit" class="btn-primary h-9 px-4 text-sm flex-1 gap-1">
                            <i class="bi bi-funnel text-xs"></i> Lọc
                        </button>
                        @if($regFilterActive)
                        <a aria-label="Xóa bộ lọc" href="{{ route('regulations.index') }}" class="btn-secondary h-9 w-9 inline-flex items-center justify-center shrink-0"><i class="bi bi-x text-sm"></i></a>
                        @endif
                    </div>
                </div>
                <div class="hidden sm:flex items-end gap-2">
                    <button type="submit" class="btn-primary h-9 px-4 text-sm gap-1.5">
                        <i class="bi bi-funnel text-xs"></i> Lọc
                    </button>
                    @if($regFilterActive)
                    <a aria-label="Xóa bộ lọc" href="{{ route('regulations.index') }}" class="btn-secondary h-9 px-3 inline-flex items-center gap-1 text-sm"><i class="bi bi-x text-sm"></i></a>
                    @endif
                    <span class="text-xs text-slate-400 dark:text-slate-500 ml-2">{{ $regulations->total() }} kết quả</span>
                </div>
            </form>
        </div>
    </details>
    <div class="card">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-700"><div class="flex items-center gap-3"><span class="grid h-10 w-10 place-items-center rounded-xl bg-pcrm-50 text-pcrm-700"><i class="bi bi-journal-text" aria-hidden="true"></i></span><div><h2 class="text-sm font-bold text-slate-900 dark:text-white">Danh sách quy chế</h2><p class="mt-1 text-xs text-slate-500">Theo dõi quy chế và các lỗi vi phạm liên quan.</p></div></div><span class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-600 dark:bg-slate-700 dark:text-slate-200">{{ number_format($regulations->total()) }} kết quả</span></div>
        <div class="card-body p-0">
            <div class="table-container border-0 rounded-none">
                <table class="table-base min-w-[750px] text-[13px]">
                    <thead>
                        <tr>
                            <x-th-sort column="name" label="Tên quy chế" />
                            <x-th-sort column="description" label="Mô tả" />
                            <x-th-sort column="violations_count" label="Số lỗi vi phạm" class="text-center" />
                            <x-th-sort column="effective_date" label="Hiệu lực từ" />
                            <x-th-sort column="status" label="Trạng thái" class="text-center" />
                            @canany(['edit-regulations', 'delete-regulations'])
                            <th class="table-th text-center">Thao tác</th>
                            @endcanany
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($regulations as $reg)
                        <tr class="table-tr-hover">
                            <td class="table-td font-medium">{{ $reg->name }}</td>
                            <td class="table-td text-sm text-slate-500 dark:text-slate-400 max-w-xs truncate">
                                {{ $reg->description ?? '—' }}
                            </td>
                            <td class="table-td text-center">
                                <a href="{{ route('violations.index', ['regulation_id' => $reg->id]) }}"
                                   class="inline-flex items-center gap-1 text-pcrm-600 dark:text-pcrm-400 hover:underline font-semibold">
                                    {{ $reg->violations_count }}
                                    <i class="bi bi-arrow-right text-xs"></i>
                                </a>
                            </td>
                            <td class="table-td text-sm">{{ $reg->effective_date ? $reg->effective_date->format('d/m/Y') : '—' }}</td>
                            <td class="table-td text-center">
                                @if($reg->is_active)
                                    <span class="badge badge-success">Hoạt động</span>
                                @else
                                    <span class="badge badge-neutral">Tạm ngưng</span>
                                @endif
                            </td>
                            @canany(['edit-regulations', 'delete-regulations'])
                            <td class="table-td text-center">
                                <div class="flex items-center justify-center gap-1">
                                    @can('edit-regulations')
                                    <button onclick='openEditRegulationModal({{ json_encode([
                                        "id"             => $reg->id,
                                        "name"           => $reg->name,
                                        "description"    => $reg->description,
                                        "effective_date" => optional($reg->effective_date)->format("Y-m-d"),
                                        "is_active"      => (bool) $reg->is_active,
                                    ]) }})'
                                            class="btn-primary btn-sm" title="Sửa" aria-label="Sửa quy chế">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    @endcan
                                    @can('delete-regulations')
                                    <button onclick="openDeleteRegulationModal({{ $reg->id }}, '{{ addslashes($reg->name) }}')"
                                            class="btn-danger btn-sm" title="Vô hiệu hóa" aria-label="Vô hiệu hóa quy chế">
                                        <i class="bi bi-slash-circle"></i>
                                    </button>
                                    @endcan
                                </div>
                            </td>
                            @endcanany
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="table-td text-center py-8 text-slate-400">
                                <i class="bi bi-journal-x text-3xl mb-2 block opacity-40"></i>
                                <p>{{ $regFilterActive ? 'Không tìm thấy quy chế phù hợp với bộ lọc.' : 'Chưa có quy chế nào.' }}</p>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($regulations->hasPages())
        <div class="card-footer">
            {{ $regulations->links() }}
        </div>
        @endif
    </div>

    <x-bulk-delete module="regulations" />
@endsection

@push('modals')
    @include('regulations.partials.create-modal')
    @include('regulations.partials.edit-modal')
    @include('regulations.partials.delete-modal')
@endpush

@push('scripts')
<script>
function openEditRegulationModal(data) {
    document.getElementById('editRegId').value         = data.id;
    document.getElementById('editRegName').value       = data.name           ?? '';
    document.getElementById('editRegDesc').value       = data.description    ?? '';
    document.getElementById('editRegEffective').value  = data.effective_date ?? '';
    document.getElementById('editRegActive').checked   = !!data.is_active;
    document.getElementById('editRegulationForm').action = '/regulations/' + data.id;
    openModal('editRegulationModal');
}
function openDeleteRegulationModal(id, name) {
    document.getElementById('deleteRegulationName').textContent = name;
    document.getElementById('deleteRegulationForm').action = '/regulations/' + id;
    openModal('deleteRegulationModal');
}

@if($errors->any() && old('_modal'))
document.addEventListener('DOMContentLoaded', function() {
    @if(old('_modal') === 'editRegulationModal')
    openEditRegulationModal({
        id:             '{{ old("_edit_id") }}',
        name:           '{{ old("name") }}',
        description:    '{{ old("description") }}',
        effective_date: '{{ old("effective_date") }}',
        is_active:      {{ old('is_active') ? 'true' : 'false' }},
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
    document.querySelectorAll('[data-regulation-dropdown]').forEach((select, index) => {
        if (!select.id) select.id = 'regulation-select-' + index;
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
