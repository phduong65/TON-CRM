@extends('layouts.admin')

@section('title', 'Thiết bị, tài sản')
@section('page-title', 'Thiết bị, tài sản')
@section('page-subtitle', 'Quản lý thiết bị, phần mềm, người đang giữ và biên bản bàn giao')
@section('breadcrumb', 'Tài sản')

@section('page-actions')
@can('assign-assets')
<button type="button" class="btn-primary" onclick="openModal('handover-asset')"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Bàn giao tài sản</button>
<a href="{{ route('assets.index', ['tab' => 'holders']) }}" class="btn-secondary"><i class="bi bi-box-arrow-in-left" aria-hidden="true"></i> Thu hồi tài sản</a>
@endcan
@can('create-assets')
<button type="button" class="btn-secondary" onclick="openModal('create-asset')"><i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm tài sản</button>
<button type="button" class="btn-secondary" onclick="openModal('import-assets')"><i class="bi bi-upload" aria-hidden="true"></i> Nhập từ file</button>
@endcan
@endsection

@section('content')
@php
    $money = fn ($v) => number_format((float) $v, 0, ',', '.');
    $statusBadge = ['stock' => 'badge-info', 'in_use' => 'badge-success', 'repair' => 'badge-warning', 'lost' => 'badge-danger', 'disposed' => 'badge-neutral'];
    $tabs = ['list' => ['Danh sách tài sản', 'bi-pc-display'], 'holders' => ['Người đang giữ', 'bi-person-check'], 'categories' => ['Nhóm tài sản', 'bi-tags'], 'documents' => ['Phiếu bàn giao / thu hồi', 'bi-file-earmark-text'], 'recall' => ['Cần thu hồi', 'bi-exclamation-triangle']];
@endphp

@if(session('asset_doc'))
<div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-100" role="status">
    <span>Phiếu đã được lập và không thể sửa. Bạn có thể in để hai bên ký.</span>
    <a class="btn-secondary" target="_blank" rel="noopener" href="{{ route('asset-documents.print', (int) session('asset_doc')) }}"><i class="bi bi-printer" aria-hidden="true"></i> In phiếu</a>
</div>
@endif

@if(session('asset_doc') && session('asset_print_after'))
<script>window.addEventListener('load', function () { window.open(@json(route('asset-documents.print', ['document' => session('asset_doc'), 'print' => 1])), '_blank', 'noopener'); });</script>
@endif

<div class="mb-5 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6" aria-label="Số liệu tài sản">
    @foreach([
        ['Tổng tài sản', number_format($stats['count']), 'bi-pc-display', 'bg-pcrm-800', 'Tài sản chưa thanh lý'],
        ['Nguyên giá', $money($stats['original']).' đ', 'bi-cash-stack', 'bg-slate-800', 'Giá trị ban đầu'],
        ['Giá trị còn lại', $money($stats['residual']).' đ', 'bi-graph-down', 'bg-indigo-900', 'Sau khấu hao'],
        ['Đang giao', number_format($stats['held']), 'bi-person-workspace', 'bg-emerald-800', 'Lượt bàn giao còn hiệu lực'],
        ['Cần thu hồi', number_format($stats['recall']), 'bi-exclamation-triangle', 'bg-rose-800', 'Nhân viên đã nghỉ'],
        ['Sắp gia hạn', number_format($stats['renewal']), 'bi-arrow-repeat', 'bg-amber-800', 'Trong 30 ngày hoặc quá hạn'],
    ] as [$label, $value, $icon, $tone, $caption])
    <div class="min-w-0 rounded-xl {{ $tone }} p-4 text-white"><div class="flex items-start justify-between gap-2"><p class="text-xs font-semibold text-white/85">{{ $label }}</p><span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-white/15 text-white"><i class="bi {{ $icon }}" aria-hidden="true"></i></span></div><p class="mt-2 break-words text-lg font-bold leading-tight tabular-nums text-white">{{ $value }}</p><p class="mt-1 text-xs text-white/75">{{ $caption }}</p></div>
    @endforeach
</div>

<nav class="card mb-4 flex flex-wrap gap-2 p-2" aria-label="Chế độ xem tài sản">
    @foreach($tabs as $key => $t)
    <a href="{{ route('assets.index', ['tab' => $key]) }}" @if($tab === $key) aria-current="page" @endif
       class="{{ $tab === $key ? 'btn-primary' : 'btn-secondary' }} btn-sm">
        <i class="bi {{ $t[1] }}" aria-hidden="true"></i>{{ $t[0] }} @if($key === 'recall')<span class="rounded-md bg-white/15 px-1.5 py-0.5 tabular-nums">{{ $recall->count() }}</span>@endif
    </a>
    @endforeach
</nav>

@if($tab === 'list')
<details class="card relative z-20 mb-4" style="overflow: visible" id="asset-filters">
    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-slate-700 dark:text-slate-200">
        <span class="inline-flex items-center gap-2"><i class="bi bi-funnel text-pcrm-700 dark:text-pcrm-300" aria-hidden="true"></i> Bộ lọc tài sản</span>
        <span class="inline-flex items-center gap-2 text-xs font-medium text-slate-500"><span>Thu gọn / mở rộng</span><i class="bi bi-chevron-down" aria-hidden="true"></i></span>
    </summary>
<form method="GET" action="{{ route('assets.index') }}" class="flex flex-wrap items-end gap-3 border-t border-slate-100 p-4 dark:border-slate-700">
    <input type="hidden" name="tab" value="list">
    <div class="min-w-48 flex-1"><label for="asset-search" class="form-label">Tìm kiếm</label><input id="asset-search" name="search" class="form-input" value="{{ request('search') }}" placeholder="Mã, tên, số serial..."></div>
    <div class="min-w-36"><label for="asset-type" class="form-label">Loại</label><select class="form-input" id="asset-type" name="type"><option value="">Tất cả</option>@foreach(\App\Models\AssetCategory::TYPES as $key => $label)<option value="{{ $key }}" @selected(request('type') === $key)>{{ $label }}</option>@endforeach</select></div>
    <div class="min-w-36"><label for="asset-category" class="form-label">Nhóm</label><select class="form-input" id="asset-category" name="category"><option value="">Tất cả</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected((string) request('category') === (string) $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="min-w-36"><label for="asset-status" class="form-label">Trạng thái</label><select class="form-input" id="asset-status" name="status"><option value="">Tất cả</option>@foreach(\App\Models\Asset::STATUSES as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach</select></div>
    @if($branches->count() > 1)<div class="min-w-36"><label for="asset-branch" class="form-label">Chi nhánh</label><select class="form-input" id="asset-branch" name="branch"><option value="">Tất cả</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((string) request('branch') === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></div>@endif
    <div class="min-w-56"><x-employee-combobox name="employee_id" :employees="$employees" :selected="request('employee_id')" label="Người đang giữ" /></div>
    <details class="relative" id="asset-column-menu">
        <summary class="btn-secondary list-none cursor-pointer select-none"><i class="bi bi-layout-three-columns" aria-hidden="true"></i> Cột hiển thị <i class="bi bi-chevron-down text-xs" aria-hidden="true"></i></summary>
        <div class="absolute left-0 z-30 mt-1 max-h-[min(60vh,24rem)] w-52 space-y-1 overflow-y-auto rounded-xl border border-slate-200 bg-white p-3 text-sm shadow-lg dark:border-slate-700 dark:bg-slate-800">
            @foreach(\App\Http\Controllers\AssetsController::COLUMNS as $key => $label)<label class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 hover:bg-slate-50 dark:hover:bg-slate-700"><input type="checkbox" name="cols[]" value="{{ $key }}" @checked(in_array($key, $columns, true))>{{ $label }}</label>@endforeach
        </div>
    </details>
    <button class="btn-primary" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Lọc</button><a class="btn-secondary" href="{{ route('assets.index') }}">Xoá lọc</a>
</form>
</details>
<script>
    document.getElementById('asset-column-menu').addEventListener('toggle', function () {
        if (!this.open) return;
        const panel = this.querySelector('div');
        panel.style.left = '0';
        panel.style.right = 'auto';
        if (panel.getBoundingClientRect().right > window.innerWidth - 12) {
            panel.style.left = 'auto';
            panel.style.right = '0';
        }
    });
    document.addEventListener('click', function (event) {
        const menu = document.getElementById('asset-column-menu');
        if (menu && menu.open && !menu.contains(event.target)) menu.open = false;
    });
    document.addEventListener('keydown', function (event) {
        const menu = document.getElementById('asset-column-menu');
        if (event.key === 'Escape' && menu && menu.open) {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
</script>

<div class="card overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 text-sm dark:border-slate-700"><div><h2 class="font-bold">Danh sách tài sản <span class="ml-1 rounded-md bg-pcrm-50 px-2 py-1 text-xs text-pcrm-700 dark:bg-pcrm-950 dark:text-pcrm-200">{{ $assets->total() }}</span></h2><p class="mt-1 text-xs text-slate-500">Theo dõi trạng thái, giá trị và người đang giữ tài sản.</p></div><p class="text-xs text-slate-500">Giá trị còn lại tính khấu hao đường thẳng theo tháng tròn</p></div>
    <div class="max-h-[65dvh] overflow-auto">
        <table class="w-full min-w-[900px] text-[13px] tabular-nums">
            @php
                $sortable = ['category', 'branch', 'serial_no', 'purchase_date', 'original_value', 'status', 'condition', 'vendor', 'renewal'];
                $rightCols = ['original_value', 'residual'];
            @endphp
            <thead class="sticky top-0 z-10"><tr>
                <x-th-sort column="code" label="Mã · Tên" data-mcard-title />
                @foreach($columns as $col)
                    @if(in_array($col, $sortable, true))
                        <x-th-sort :column="$col" :label="\App\Http\Controllers\AssetsController::COLUMNS[$col]" :class="'whitespace-nowrap '.(in_array($col, $rightCols, true) ? 'text-right' : '')" />
                    @else
                        <th class="table-th whitespace-nowrap {{ in_array($col, $rightCols, true) ? 'text-right' : '' }}">{{ \App\Http\Controllers\AssetsController::COLUMNS[$col] }}</th>
                    @endif
                @endforeach
                <th class="table-th">Thao tác</th>
            </tr></thead>
            <tbody>
            @forelse($assets as $asset)
            @php
                $due = $asset->isDigital() && $asset->renewal_date && ! in_array($asset->status, ['disposed', 'lost'], true) ? (int) today()->diffInDays($asset->renewal_date, false) : null;
                $editData = [
                    'id' => $asset->id, 'code' => $asset->code, 'name' => $asset->name, 'asset_category_id' => $asset->asset_category_id, 'branch_id' => $asset->branch_id,
                    'purchase_date' => $asset->purchase_date?->toDateString(), 'original_value' => (string) (float) $asset->original_value, 'useful_life_months' => $asset->useful_life_months,
                    'status' => $asset->status, 'disposed_on' => $asset->disposed_on?->toDateString(), 'condition' => $asset->condition, 'serial_no' => $asset->serial_no, 'vendor' => $asset->vendor,
                    'plan_name' => $asset->plan_name, 'seats' => $asset->seats, 'renewal_date' => $asset->renewal_date?->toDateString(), 'renewal_cycle_months' => $asset->renewal_cycle_months,
                    'renewal_cost' => $asset->renewal_cost !== null ? (string) (float) $asset->renewal_cost : null, 'account_ref' => $asset->account_ref, 'note' => $asset->note,
                ];
            @endphp
            <tr class="border-b border-slate-200 last:border-0 dark:border-slate-700">
                <td class="min-w-52 px-4 py-3"><a class="font-semibold hover:underline" href="{{ route('assets.show', $asset) }}">{{ $asset->name }}</a><p class="mt-0.5 font-mono text-xs text-slate-500">{{ $asset->code }}</p></td>
                @foreach($columns as $col)
                <td class="px-4 py-3 {{ in_array($col, ['original_value', 'residual'], true) ? 'whitespace-nowrap text-right' : '' }}">
                    @switch($col)
                        @case('category'){{ $asset->category?->name }}@break
                        @case('branch'){{ $asset->branch?->name }}@break
                        @case('serial_no'){{ $asset->serial_no ?: '—' }}@break
                        @case('purchase_date'){{ $asset->purchase_date?->format('d/m/Y') ?? '—' }}@break
                        @case('original_value'){{ $money($asset->original_value) }}@break
                        @case('residual'){{ $money($residuals[$asset->id] ?? 0) }}@break
                        @case('status')<span class="badge whitespace-nowrap {{ $statusBadge[$asset->status] ?? 'badge-neutral' }}">{{ $asset->statusLabel() }}</span>@break
                        @case('holder')
                            <div class="flex flex-wrap gap-1.5">
                                @forelse($asset->openAssignments as $assignment)
                                    @php
                                        $holder = $assignment->employee;
                                        $holderActive = $holder && $holder->is_active && ! $holder->trashed();
                                        $holderClasses = 'inline-flex max-w-full items-center gap-1.5 rounded-md px-2 py-1 text-xs font-medium '.($holderActive ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' : 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-200');
                                    @endphp
                                    @if(auth()->user()->can('access-hr') && auth()->user()->canAny(['view-employees', 'view-hr-profiles']))
                                        @if($holder && ! $holder->trashed())
                                            <a href="{{ route('employees.show', $holder) }}" data-employee-drawer class="{{ $holderClasses }} hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2" title="Xem hồ sơ {{ $holder->name }}">
                                                <i class="bi bi-person" aria-hidden="true"></i><span>{{ $holder->name }}</span><span class="opacity-75">· {{ $holderActive ? 'Đang làm' : 'Đã nghỉ' }}</span>
                                            </a>
                                        @else
                                            <span class="{{ $holderClasses }}"><i class="bi bi-person" aria-hidden="true"></i>{{ $holder?->name ?? 'Nhân viên không còn hoạt động' }} <span class="opacity-75">· Đã nghỉ</span></span>
                                        @endif
                                    @else
                                        <span class="{{ $holderClasses }}"><i class="bi bi-person" aria-hidden="true"></i>{{ $holder?->name ?? 'Nhân viên không còn hoạt động' }} <span class="opacity-75">· {{ $holderActive ? 'Đang làm' : 'Đã nghỉ' }}</span></span>
                                    @endif
                                @empty
                                    <span class="text-xs text-slate-400">Chưa giao</span>
                                @endforelse
                            </div>
                            @break
                        @case('condition'){{ $asset->condition ?: '—' }}@break
                        @case('vendor'){{ $asset->vendor ?: '—' }}@break
                        @case('renewal')
                            @if($asset->isDigital() && $asset->renewal_date)<span class="whitespace-nowrap">{{ $asset->renewal_date->format('d/m/Y') }}</span>@if($due !== null && $due <= \App\Http\Controllers\AssetsController::RENEWAL_DAYS) <span class="badge {{ $due < 0 ? 'badge-danger' : 'badge-warning' }}">{{ $due < 0 ? 'Quá hạn' : 'Còn '.$due.' ngày' }}</span>@endif @else<span class="text-slate-400">—</span>@endif
                            @break
                    @endswitch
                </td>
                @endforeach
                <td class="px-4 py-3"><div class="flex items-center gap-2">
                    <a class="btn-primary btn-sm" href="{{ route('assets.show', $asset) }}" aria-label="Chi tiết {{ $asset->code }}" title="Xem chi tiết"><i class="bi bi-eye" aria-hidden="true"></i></a>
                    @can('edit-assets')
                    <button type="button" class="btn-primary btn-sm" data-action="{{ route('assets.update', $asset) }}" data-asset="{{ json_encode($editData) }}" onclick="openEditAssetModal(this)"><i class="bi bi-pencil-square" aria-hidden="true"></i> Sửa</button>
                    @if($asset->isDigital() && $asset->renewal_cycle_months && ! in_array($asset->status, ['disposed', 'lost'], true))
                    <button type="button" class="btn-primary btn-sm whitespace-nowrap" data-action="{{ route('assets.renew', $asset) }}" data-id="{{ $asset->id }}" data-name="{{ $asset->name }}" data-cycle="{{ $asset->renewal_cycle_months }}" data-cost="{{ $asset->renewal_cost !== null ? (string) (float) $asset->renewal_cost : '' }}" onclick="openRenewAssetModal(this)"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Gia hạn</button>
                    @endif
                    @endcan
                    @can('delete-assets')
                    <button type="button" class="btn-danger btn-sm" data-action="{{ route('assets.destroy', $asset) }}" data-name="{{ $asset->code }} · {{ $asset->name }}" onclick="openDeleteAssetModal(this)" aria-label="Xoá tài sản {{ $asset->code }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
                    @endcan
                </div></td>
            </tr>
            @empty
            <tr><td colspan="{{ count($columns) + 2 }}" class="p-10 text-center text-slate-500">Chưa có tài sản phù hợp trong phạm vi được cấp quyền.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 p-4 dark:border-slate-700"><div>{{ $assets->links() }}</div>
        @can('export-assets')<a class="btn-secondary" href="{{ route('assets.export', request()->only(['search', 'type', 'category', 'status', 'branch', 'employee_id', 'renewal'])) }}"><i class="bi bi-download" aria-hidden="true"></i> Xuất Excel</a>@endcan
    </div>
</div>

@elseif($tab === 'holders')
<form method="GET" action="{{ route('assets.index') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
    <input type="hidden" name="tab" value="holders">
    <div class="min-w-64"><x-employee-combobox name="employee_id" :employees="$employees" :selected="request('employee_id')" label="Nhân viên" /></div>
    <button class="btn-primary" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Lọc</button><a class="btn-secondary" href="{{ route('assets.index', ['tab' => 'holders']) }}">Xoá lọc</a>
</form>
<div class="space-y-4">
    @forelse($holders as $holder)
    @php($emp = $holderEmployees[$holder->employee_id] ?? null)
    @php($rows = $holderRows[$holder->employee_id] ?? collect())
    <section class="card overflow-hidden">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-700">
            <div class="flex items-center gap-3"><span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-pcrm-950 dark:text-pcrm-200"><i class="bi bi-person-badge" aria-hidden="true"></i></span><div><p class="font-semibold">{{ $emp?->name }} <span class="font-mono text-xs font-normal text-slate-500">{{ $emp?->code }}</span>@if($emp && ! $emp->is_active) <span class="badge badge-danger">Đã nghỉ việc{{ $emp->resigned_on ? ' '.$emp->resigned_on->format('d/m/Y') : '' }}</span>@endif</p>
                <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-slate-500"><span>{{ $emp?->team?->name }} · {{ $emp?->branch?->name }}</span><span class="rounded-md bg-pcrm-50 px-2 py-0.5 font-semibold text-pcrm-700 dark:bg-pcrm-950 dark:text-pcrm-200">{{ $rows->count() }} tài sản đang giữ</span></div></div></div>
            @can('assign-assets')@if($rows->isNotEmpty())<button type="button" class="btn-primary" onclick="openModal('return-{{ $holder->employee_id }}')"><i class="bi bi-box-arrow-in-left" aria-hidden="true"></i> Thu hồi</button>@endif @endcan
        </header>
        <div class="overflow-x-auto"><table class="w-full min-w-[650px] text-sm"><thead><tr><th class="table-th">Mã · Tên</th><th class="table-th">Nhóm</th><th class="table-th">Ngày giao</th><th class="table-th">Tình trạng lúc giao</th><th class="table-th">Phiếu</th></tr></thead><tbody>
        @foreach($rows as $a)
        <tr class="border-b border-slate-200 last:border-0 dark:border-slate-700"><td class="px-4 py-2"><a class="hover:underline" href="{{ route('assets.show', $a->asset_id) }}"><span class="font-mono text-xs">{{ $a->asset?->code }}</span> · {{ $a->asset?->name }}</a></td><td class="px-4 py-2">{{ $a->asset?->category?->name }}</td><td class="px-4 py-2">{{ $a->assigned_on->format('d/m/Y') }}</td><td class="px-4 py-2">{{ $a->condition_out ?: '—' }}</td><td class="px-4 py-2"><a class="hover:underline" target="_blank" rel="noopener" href="{{ route('asset-documents.print', $a->handover_document_id) }}">{{ $a->handoverDocument?->doc_no }}</a></td></tr>
        @endforeach
        </tbody></table></div>
    </section>
    @empty
    <div class="card p-10 text-center text-slate-500">Hiện không có nhân viên nào đang giữ tài sản.</div>
    @endforelse
    <div>{{ $holders->links() }}</div>
</div>

@elseif($tab === 'categories')
<div class="card overflow-hidden">
    <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 text-sm dark:border-slate-700"><div><h2 class="font-bold">Nhóm tài sản <span class="ml-1 rounded-md bg-pcrm-50 px-2 py-1 text-xs text-pcrm-700 dark:bg-pcrm-950 dark:text-pcrm-200">{{ $categories->count() }}</span></h2><p class="mt-1 text-xs text-slate-500">Phân loại và thiết lập khấu hao mặc định.</p></div>
        @can('edit-assets')<button type="button" class="btn-primary" onclick="openModal('create-asset-category')"><i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm nhóm</button>@endcan</div>
    <div class="overflow-x-auto"><table class="w-full min-w-[760px] text-sm"><thead><tr>@foreach(['Tên nhóm', 'Loại', 'Chi nhánh', 'Khấu hao mặc định', 'Tài sản', 'Trạng thái', 'Thao tác'] as $label)<th class="table-th">{{ $label }}</th>@endforeach</tr></thead><tbody>
    @forelse($categories as $c)
    <tr class="border-b border-slate-200 last:border-0 dark:border-slate-700">
        <td class="px-4 py-3 font-semibold">{{ $c->name }}</td><td class="px-4 py-3">{{ $c->typeLabel() }}</td><td class="px-4 py-3">{{ $c->branch?->name ?? 'Mọi chi nhánh' }}</td>
        <td class="px-4 py-3">{{ $c->default_useful_life_months ? $c->default_useful_life_months.' tháng' : '—' }}</td><td class="px-4 py-3">{{ $c->assets_count }}</td>
        <td class="px-4 py-3"><span class="badge {{ $c->is_active ? 'badge-success' : 'badge-neutral' }}">{{ $c->is_active ? 'Đang dùng' : 'Ngưng' }}</span></td>
        <td class="px-4 py-3">@can('edit-assets')<div class="flex items-center gap-2">
            <button type="button" class="btn-primary btn-sm" data-action="{{ route('asset-categories.update', $c) }}" data-category="{{ json_encode($c->only(['id', 'name', 'type', 'branch_id', 'default_useful_life_months', 'sort_order', 'is_active'])) }}" onclick="openEditAssetCategoryModal(this)"><i class="bi bi-pencil-square" aria-hidden="true"></i> Sửa</button>
            <button type="button" class="btn-danger btn-sm" data-action="{{ route('asset-categories.destroy', $c) }}" data-name="{{ $c->name }}" onclick="openDeleteAssetCategoryModal(this)" aria-label="Xoá nhóm {{ $c->name }}"><i class="bi bi-trash" aria-hidden="true"></i></button></div>@endcan</td>
    </tr>
    @empty<tr><td colspan="7" class="p-10 text-center text-slate-500">Chưa có nhóm tài sản. Thêm nhóm trước khi thêm tài sản.</td></tr>@endforelse
    </tbody></table></div>
</div>

@elseif($tab === 'recall')
<section class="card overflow-hidden"><div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-700"><div><h2 class="font-bold">Tài sản cần thu hồi</h2><p class="mt-1 text-sm text-slate-500">Nhân viên đã nghỉ việc nhưng còn giữ tài sản trong phạm vi quản lý.</p></div><span class="rounded-lg bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 dark:bg-rose-950 dark:text-rose-200">{{ $recall->count() }} nhân viên</span></div>
<div class="divide-y divide-slate-100 dark:divide-slate-700">@forelse($recall as $employeeId => $rows)<div class="flex flex-wrap items-center justify-between gap-4 px-5 py-4"><div class="flex min-w-0 items-start gap-3"><span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-rose-50 text-rose-700 dark:bg-rose-950 dark:text-rose-200"><i class="bi bi-person-exclamation" aria-hidden="true"></i></span><div class="min-w-0"><p class="font-semibold">{{ $rows->first()->employee?->name ?? 'Nhân viên không còn hoạt động' }} <span class="font-mono text-xs font-normal text-slate-500">{{ $rows->first()->employee?->code }}</span></p><p class="mt-1 break-words text-sm text-slate-500">{{ $rows->count() }} tài sản · {{ $rows->map(fn ($r) => $r->asset?->code)->filter()->implode(', ') }}</p></div></div><a class="btn-primary btn-sm" href="{{ route('assets.index', ['tab' => 'holders', 'employee_id' => $employeeId]) }}"><i class="bi bi-box-arrow-in-left" aria-hidden="true"></i> Mở để thu hồi</a></div>@empty<div class="p-10 text-center"><i class="bi bi-check-circle text-2xl text-emerald-700" aria-hidden="true"></i><p class="mt-3 font-semibold">Không có tài sản cần thu hồi</p><p class="mt-1 text-sm text-slate-500">Chưa có nhân viên đã nghỉ việc còn giữ tài sản.</p></div>@endforelse</div></section>
@else
<form method="GET" action="{{ route('assets.index') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
    <input type="hidden" name="tab" value="documents">
    <div class="min-w-64"><x-employee-combobox name="employee_id" :employees="$employees" :selected="request('employee_id')" label="Nhân viên" /></div>
    <button class="btn-primary" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Lọc</button><a class="btn-secondary" href="{{ route('assets.index', ['tab' => 'documents']) }}">Xoá lọc</a>
</form>
<div class="card overflow-hidden">
    <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-700"><h2 class="font-bold">Phiếu bàn giao / thu hồi</h2><p class="mt-1 text-xs text-slate-500">Tra cứu {{ $documents->total() }} phiếu trong phạm vi quản lý.</p></div><div class="overflow-x-auto"><table class="w-full min-w-[760px] text-sm"><thead><tr><x-th-sort column="doc_no" label="Số phiếu" /><x-th-sort column="kind" label="Loại" /><x-th-sort column="employee" label="Nhân viên" /><x-th-sort column="branch" label="Chi nhánh" /><x-th-sort column="issued_on" label="Ngày lập" /><x-th-sort column="items_count" label="Số tài sản" /><th class="table-th">Thao tác</th></tr></thead><tbody>
    @forelse($documents as $d)
    <tr class="border-b border-slate-200 last:border-0 dark:border-slate-700">
        <td class="px-4 py-3 font-mono text-xs">{{ $d->doc_no }}</td><td class="px-4 py-3"><span class="badge {{ $d->kind === 'return' ? 'badge-warning' : 'badge-info' }}">{{ $d->kind === 'return' ? 'Thu hồi' : 'Bàn giao' }}</span></td>
        <td class="px-4 py-3">{{ $d->employee?->name }} <span class="font-mono text-xs text-slate-500">{{ $d->employee?->code }}</span></td><td class="px-4 py-3">{{ $d->branch?->name }}</td>
        <td class="px-4 py-3">{{ $d->issued_on->format('d/m/Y') }}</td><td class="px-4 py-3">{{ $d->handover_items_count + $d->return_items_count }}</td>
        <td class="px-4 py-3"><a class="btn-primary btn-sm" target="_blank" rel="noopener" href="{{ route('asset-documents.print', $d) }}"><i class="bi bi-printer" aria-hidden="true"></i> In</a></td>
    </tr>
    @empty<tr><td colspan="7" class="p-10 text-center text-slate-500">Chưa có phiếu bàn giao hoặc thu hồi.</td></tr>@endforelse
    </tbody></table></div>
    <div class="border-t border-slate-200 p-4 dark:border-slate-700">{{ $documents->links() }}</div>
</div>
@endif
@endsection

@push('modals')
@can('create-assets')
@include('assets.partials.create-modal')
@include('assets.partials.import-modal')
@endcan
@can('edit-assets')
@include('assets.partials.edit-modal')
@include('assets.partials.renew-modal')
@include('assets.partials.category-modals')
@endcan
@can('delete-assets')
@include('assets.partials.delete-modal')
@endcan
@can('assign-assets')
@include('assets.partials.handover-modal')
@if($tab === 'holders')
@foreach($holders as $holder)
@if(($holderRows[$holder->employee_id] ?? collect())->isNotEmpty() && isset($holderEmployees[$holder->employee_id]))
@include('assets.partials.return-modal', ['employee' => $holderEmployees[$holder->employee_id], 'assignments' => $holderRows[$holder->employee_id]])
@endif
@endforeach
<div id="asset-return-preview" class="fixed inset-0 z-[60] hidden items-center justify-center bg-slate-950/60 p-3" role="dialog" aria-modal="true" aria-labelledby="asset-return-preview-title">
    <div class="flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl bg-white shadow-xl dark:bg-slate-800">
        <header class="flex items-center justify-between border-b border-slate-200 p-5 dark:border-slate-700"><h2 id="asset-return-preview-title" class="text-lg font-bold">Xem trước phiếu thu hồi</h2><button type="button" class="btn-secondary btn-sm" onclick="closeAssetReturnPreview()"><i class="bi bi-x-lg" aria-hidden="true"></i> Đóng</button></header>
        <div class="min-h-0 overflow-auto bg-stone-200 p-5"><article class="mx-auto min-h-96 max-w-3xl bg-white p-8 text-sm leading-relaxed text-black shadow-lg sm:p-16" style="font-family: 'Times New Roman', serif"><div class="grid grid-cols-2 gap-3 text-center font-bold"><p id="asset-return-preview-company"></p><p>CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM<br><u>Độc lập – Tự do – Hạnh phúc</u></p></div><p class="mt-3 text-right italic">Ngày <span id="asset-return-preview-date"></span></p><h3 class="mt-8 text-center text-lg font-bold">BIÊN BẢN THU HỒI TÀI SẢN, THIẾT BỊ</h3><p class="mt-2 text-center">Số: (chưa lưu)</p><p class="mt-6"><strong>Bên giao:</strong> <span id="asset-return-preview-employee"></span></p><p class="mt-2"><strong>Bên nhận:</strong> <span id="asset-return-preview-recipient"></span></p><p class="mt-3">Hai bên thống nhất thu hồi các tài sản, thiết bị sau:</p><div class="overflow-x-auto"><table class="mt-2 w-full min-w-[650px] border-collapse"><thead><tr>@foreach(['STT', 'Mã', 'Tài sản, thiết bị', 'Thông tin', 'Nguyên giá (đ)', 'Giá trị hiện tại (đ)', 'Hiện trạng'] as $heading)<th class="border border-black bg-slate-100 p-2">{{ $heading }}</th>@endforeach</tr></thead><tbody id="asset-return-preview-items"></tbody></table></div><p class="mt-4">Bên nhận đã kiểm tra, xác nhận hiện trạng tài sản như trên.</p><p class="mt-2 font-bold">Nếu nhân sự làm mất, hư hỏng thì có trách nhiệm bồi thường theo giá trị tài sản, thiết bị.</p><p class="mt-3">Ghi chú: <span id="asset-return-preview-note"></span></p><div class="mt-10 grid grid-cols-2 text-center font-bold"><p>BÊN NHẬN<br><span class="font-normal italic">(Ký, ghi rõ họ tên)</span></p><p>BÊN GIAO<br><span class="font-normal italic">(Ký, ghi rõ họ tên)</span></p></div></article></div>
        <footer class="flex justify-end gap-2 border-t border-slate-200 p-4 dark:border-slate-700"><button type="button" class="btn-secondary" onclick="closeAssetReturnPreview()">Quay lại sửa</button><button type="button" class="btn-primary" onclick="saveAssetReturnPreview()"><i class="bi bi-printer" aria-hidden="true"></i> Lưu và in</button></footer>
    </div>
</div>
<script>
const returnPhotoLimit = 5 * 1024 * 1024;
function resetReturnPhoto(container) {
    const input = container.querySelector('[data-photo-input]');
    container.dataset.version = String(Number(container.dataset.version || 0) + 1);
    if (container.dataset.url) URL.revokeObjectURL(container.dataset.url);
    delete container.dataset.url;
    input.value = ''; input.setCustomValidity('');
    container.querySelector('[data-photo-preview]').classList.add('hidden');
    container.querySelector('[data-photo-preview]').removeAttribute('src');
    container.querySelector('[data-photo-placeholder]').classList.remove('hidden');
    container.querySelector('[data-photo-remove]').classList.add('hidden');
    container.querySelector('[data-photo-name]').textContent = 'Ảnh hiện trạng';
    container.querySelector('[data-photo-info]').textContent = 'JPG, PNG hoặc WebP · ảnh trên 5 MB sẽ được nén tự động';
    container.querySelector('[data-photo-action]').textContent = 'Chọn ảnh';
    container.querySelector('[data-photo-error]').classList.add('hidden');
}
async function compressReturnPhoto(file) {
    const bitmap = await createImageBitmap(file);
    try {
        let scale = Math.min(1, 2560 / Math.max(bitmap.width, bitmap.height));
        for (let attempt = 0; attempt < 7; attempt++) {
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(bitmap.width * scale));
            canvas.height = Math.max(1, Math.round(bitmap.height * scale));
            const context = canvas.getContext('2d');
            if (!context) throw new Error('Trình duyệt không hỗ trợ xử lý ảnh.');
            context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/webp', Math.max(0.45, 0.85 - attempt * 0.08)));
            if (blob && blob.type === 'image/webp' && blob.size <= returnPhotoLimit) return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.webp', {type: blob.type});
            scale *= 0.8;
        }
        throw new Error('Không thể nén ảnh xuống dưới 5 MB. Vui lòng chọn ảnh khác.');
    } finally { bitmap.close(); }
}
document.addEventListener('change', async function (event) {
    const input = event.target.closest('[data-photo-input]');
    if (!input) return;
    const container = input.closest('[data-return-photo]');
    const file = input.files[0];
    if (!file) { resetReturnPhoto(container); return; }
    const version = String(Number(container.dataset.version || 0) + 1); container.dataset.version = version;
    const info = container.querySelector('[data-photo-info]');
    const error = container.querySelector('[data-photo-error]');
    error.classList.add('hidden'); input.setCustomValidity('Đang xử lý ảnh, vui lòng đợi.');
    info.textContent = file.size > returnPhotoLimit ? 'Đang nén ảnh…' : 'Đang kiểm tra ảnh…';
    try {
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) throw new Error('Chỉ hỗ trợ ảnh JPG, PNG hoặc WebP.');
        if (file.size > 50 * 1024 * 1024) throw new Error('Ảnh quá lớn để xử lý. Vui lòng chọn ảnh dưới 50 MB.');
        const result = file.size > returnPhotoLimit ? await compressReturnPhoto(file) : file;
        if (container.dataset.version !== version) return;
        const probe = await createImageBitmap(result); probe.close();
        if (container.dataset.version !== version) return;
        if (result !== file) { const transfer = new DataTransfer(); transfer.items.add(result); input.files = transfer.files; }
        if (container.dataset.url) URL.revokeObjectURL(container.dataset.url);
        container.dataset.url = URL.createObjectURL(result);
        const preview = container.querySelector('[data-photo-preview]'); preview.src = container.dataset.url; preview.classList.remove('hidden');
        container.querySelector('[data-photo-placeholder]').classList.add('hidden');
        container.querySelector('[data-photo-name]').textContent = result.name;
        info.textContent = (result.size / (1024 * 1024)).toFixed(2) + ' MB' + (result !== file ? ' · Đã nén từ ' + (file.size / (1024 * 1024)).toFixed(2) + ' MB' : ' · Sẵn sàng tải lên');
        container.querySelector('[data-photo-action]').textContent = 'Thay ảnh';
        container.querySelector('[data-photo-remove]').classList.remove('hidden'); input.setCustomValidity('');
    } catch (err) {
        if (container.dataset.version !== version) return;
        resetReturnPhoto(container); error.textContent = err.message || 'Không thể đọc ảnh. Vui lòng chọn ảnh khác.'; error.classList.remove('hidden');
    }
});
document.addEventListener('click', function (event) {
    const button = event.target.closest('[data-photo-remove]');
    if (button) resetReturnPhoto(button.closest('[data-return-photo]'));
});
let assetReturnPreviewForm = null;
function previewAssetReturn(id) {
    const form = document.getElementById(id + '-form');
    const rows = Array.from(form.querySelectorAll('[data-return-item]')).filter(row => row.querySelector('input[type=checkbox]').checked);
    if (!form.reportValidity() || !rows.length) { if (!rows.length) alert('Vui lòng chọn ít nhất một tài sản thu hồi.'); return; }
    assetReturnPreviewForm = form;
    document.getElementById('asset-return-preview-employee').textContent = form.dataset.employee;
    document.getElementById('asset-return-preview-company').textContent = form.dataset.company || '';
    document.getElementById('asset-return-preview-recipient').textContent = form.dataset.company || '—';
    document.getElementById('asset-return-preview-date').textContent = form.elements.returned_on.value.split('-').reverse().join('/');
    document.getElementById('asset-return-preview-note').textContent = form.elements.note.value || '—';
    const body = document.getElementById('asset-return-preview-items'); body.replaceChildren();
    const formatMoney = value => Number(value || 0).toLocaleString('vi-VN');
    rows.forEach((row, index) => { const tr = document.createElement('tr'); const percentage = row.querySelector('input[type=number]').value; const description = row.querySelector('input[name^=descriptions]').value; [index + 1, row.dataset.code, row.dataset.name, [row.dataset.category, row.dataset.serial && 'S/N ' + row.dataset.serial, row.dataset.purchase && 'Ngày mua: ' + row.dataset.purchase].filter(Boolean).join(' · '), formatMoney(row.dataset.original), formatMoney(row.dataset.residual) + ' (' + percentage + '%)', [row.querySelector('select').value, description].filter(Boolean).join(' · ')].forEach(value => { const td = document.createElement('td'); td.className = 'border border-black p-2 align-top'; td.textContent = value || '—'; tr.append(td); }); body.append(tr); });
    const modal = document.getElementById('asset-return-preview'); modal.classList.remove('hidden'); modal.classList.add('flex');
}
function closeAssetReturnPreview() { const modal = document.getElementById('asset-return-preview'); modal.classList.add('hidden'); modal.classList.remove('flex'); }
function saveAssetReturnPreview() { if (assetReturnPreviewForm) { assetReturnPreviewForm.elements.print_after.value = '1'; assetReturnPreviewForm.requestSubmit(); } }
</script>
@endif
@endcan
@endpush
@include('hr.partials.modal-script')
@include('assets.partials.script')
