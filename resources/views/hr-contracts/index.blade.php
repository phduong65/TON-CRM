@extends('layouts.admin')
@section('title', 'Hợp đồng · Sổ hợp đồng')
@section('page-title', 'Hợp đồng · Sổ hợp đồng')
@section('page-subtitle', 'Theo dõi thời hạn, thu nhập thỏa thuận, văn bản và bản ký của từng nhân viên')
@section('breadcrumb', 'Nhân sự / Hợp đồng')
@section('content')
<section class="card mb-3 overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-3 px-4 pt-3 sm:px-5">
        <h2 class="text-sm font-bold text-slate-900 dark:text-white">{{ $section === 'signed' ? 'Kho hợp đồng đã ký' : 'Tổng quan hợp đồng' }}</h2>
        <div class="inline-flex rounded-xl bg-slate-100 p-1 dark:bg-slate-800" aria-label="Chế độ xem"><a href="{{ route('hr-contracts.index', array_merge(request()->only(['search', 'employee_id', 'status', 'branch_id']), ['section' => 'register'])) }}" class="rounded-lg px-3 py-2 text-sm font-semibold {{ $section === 'register' ? 'bg-white text-pcrm-700 shadow-sm dark:bg-slate-700 dark:text-white' : 'text-slate-500 hover:text-pcrm-700 dark:text-slate-300' }}" @if($section === 'register') aria-current="page" @endif>Sổ hợp đồng</a><a href="{{ route('hr-contracts.index', array_merge(request()->only(['search', 'employee_id', 'status', 'branch_id']), ['section' => 'signed'])) }}" class="rounded-lg px-3 py-2 text-sm font-semibold {{ $section === 'signed' ? 'bg-white text-pcrm-700 shadow-sm dark:bg-slate-700 dark:text-white' : 'text-slate-500 hover:text-pcrm-700 dark:text-slate-300' }}" @if($section === 'signed') aria-current="page" @endif>Kho bản ký</a></div>
    </div>
    <div class="grid grid-cols-1 gap-2 p-4 pt-3 sm:grid-cols-2 sm:px-5 xl:grid-cols-4">
        <div class="flex items-center gap-3 rounded-xl bg-slate-800 px-4 py-3 text-white"><span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-white/15"><i class="bi bi-file-earmark-text text-lg" aria-hidden="true"></i></span><div class="min-w-0"><p class="text-xs font-medium text-white/80">Tổng hợp đồng</p><p class="mt-1 text-xl font-bold leading-none tabular-nums">{{ $summary['signed'] + $summary['missing'] }}</p></div></div>
        <div class="flex items-center gap-3 rounded-xl bg-pcrm-800 px-4 py-3 text-white"><span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-white/15"><i class="bi bi-files text-lg" aria-hidden="true"></i></span><div class="min-w-0"><p class="text-xs font-medium text-white/80">Tệp bản ký đã lưu</p><p class="mt-1 text-xl font-bold leading-none tabular-nums">{{ $summary['files'] }}</p></div></div>
        <div class="flex items-center gap-3 rounded-xl bg-emerald-800 px-4 py-3 text-white"><span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-white/15"><i class="bi bi-patch-check text-lg" aria-hidden="true"></i></span><div class="min-w-0"><p class="text-xs font-medium text-white/80">Hợp đồng có bản ký</p><p class="mt-1 text-xl font-bold leading-none tabular-nums">{{ $summary['signed'] }}</p></div></div>
        <div class="flex items-center gap-3 rounded-xl bg-rose-800 px-4 py-3 text-white"><span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-white/15"><i class="bi bi-exclamation-circle text-lg" aria-hidden="true"></i></span><div class="min-w-0"><p class="text-xs font-medium text-white/80">Chưa có bản ký</p><p class="mt-1 text-xl font-bold leading-none tabular-nums">{{ $summary['missing'] }}</p></div></div>
    </div>
</section>
<div class="card mb-3 flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 sm:px-5"><h2 class="shrink-0 text-sm font-bold text-slate-900 dark:text-white">Thao tác</h2><div class="flex flex-wrap gap-2">
<a class="{{ $section === 'signed' ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('hr-contracts.index', array_merge(request()->only(['search', 'employee_id', 'status', 'branch_id']), ['section' => $section === 'signed' ? 'register' : 'signed'])) }}"><i class="bi bi-folder2" aria-hidden="true"></i> {{ $section === 'signed' ? 'Về sổ hợp đồng' : 'Kho hợp đồng đã ký' }}</a>
@can('manage-employee-contracts')
<button type="button" class="btn-secondary" onclick="openModal('import-contracts')"><i class="bi bi-upload" aria-hidden="true"></i> Nhập từ file</button>
<a class="btn-secondary" href="{{ route('contract-templates.index', ['section' => 'company']) }}">Thông tin công ty trên hợp đồng</a>
<a class="btn-secondary" href="{{ route('contract-templates.index') }}"><i class="bi bi-folder2" aria-hidden="true"></i> Kho hợp đồng mẫu <span class="badge badge-neutral">{{ $templates->count() }}</span></a>
<button type="button" class="btn-primary" onclick="openModal('create-contract')"><i class="bi bi-plus-lg" aria-hidden="true"></i> Lập hợp đồng</button>
@endcan
</div></div>
<form method="GET" class="card mb-3 flex flex-wrap items-end gap-3 p-3 sm:px-5">
<input type="hidden" name="section" value="{{ $section }}">
<div class="min-w-48 flex-1"><label for="contract-search" class="form-label">Tìm kiếm</label><input id="contract-search" name="search" class="form-input" value="{{ request('search') }}" placeholder="Số hợp đồng, họ tên, mã nhân viên..."></div>
<div class="min-w-44"><label for="contract-branch" class="form-label">Chi nhánh</label><select class="form-input" id="contract-branch" name="branch_id"><option value="">Tất cả chi nhánh</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string) request('branch_id') === (string) $branch->id)>{{ $branch->name }}</option>@endforeach</select></div>
<div class="min-w-44"><label for="contract-status" class="form-label">Tình trạng</label><select class="form-input" id="contract-status" name="status">@foreach(['' => 'Tất cả', 'active' => 'Đang hiệu lực', 'expiring' => 'Hết hạn trong 30 ngày', 'expired' => 'Đã hết hạn', 'terminated' => 'Đã chấm dứt', 'scheduled' => 'Chưa hiệu lực'] as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach</select></div>
<div class="min-w-44"><label for="contract-employee" class="form-label">Nhân viên</label><select class="form-input" name="employee_id" id="contract-employee"><option value="">Tất cả nhân viên</option>@foreach($employees as $employee)<option value="{{ $employee->id }}" @selected((string)request('employee_id') === (string)$employee->id)>{{ $employee->code }} · {{ $employee->name }}</option>@endforeach</select></div>
@if($section === 'signed')<div class="min-w-44"><label for="signed-status" class="form-label">Bản ký</label><select class="form-input" id="signed-status" name="signed_status"><option value="">Tất cả bản ký</option><option value="has" @selected(request('signed_status') === 'has')>Đã có bản ký</option><option value="missing" @selected(request('signed_status') === 'missing')>Chưa có bản ký</option></select></div>@endif
<button class="btn-secondary" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Lọc</button><a class="btn-ghost" href="{{ route('hr-contracts.index', ['section' => $section]) }}">Xóa lọc</a>
</form>
<div class="card overflow-hidden">
<div class="flex items-center justify-between border-b border-slate-200 px-5 py-3 text-sm dark:border-slate-700"><p><strong>{{ $contracts->total() }}</strong> hợp đồng</p><p class="text-xs text-slate-500">Ngày và thu nhập theo thỏa thuận đã lưu</p></div>
@if($section === 'signed')
@include('hr-contracts.partials.signed-table')
@else
<div class="max-h-[65dvh] overflow-auto">
<table class="w-full min-w-[1450px] text-[13px] tabular-nums [&_button]:text-[13px] [&_th]:text-[13px]">
<thead class="sticky top-0 z-10"><tr><x-th-sort column="number" label="Số HĐ" class="whitespace-nowrap" /><x-th-sort column="employee" label="Họ và tên" class="whitespace-nowrap" /><x-th-sort column="type" label="Loại hợp đồng" class="whitespace-nowrap" /><x-th-sort column="drafted_on" label="Ngày lập" class="whitespace-nowrap" /><x-th-sort column="signed_on" label="Ngày ký" class="whitespace-nowrap" /><x-th-sort column="starts_on" label="Hiệu lực" class="whitespace-nowrap" /><x-th-sort column="ends_on" label="Hết hạn" class="whitespace-nowrap" /><x-th-sort column="base_salary" label="Lương HĐ" class="whitespace-nowrap" />@foreach(['Tình trạng', 'Bản ký', 'Thao tác'] as $label)<th class="table-th whitespace-nowrap">{{ $label }}</th>@endforeach</tr></thead>
<tbody>
@forelse($contracts as $contract)
<tr class="border-b border-slate-200 last:border-0 dark:border-slate-700">
<td class="whitespace-nowrap px-4 py-4 font-mono text-xs">{{ $contract->number }}</td>
<td class="min-w-48 px-4 py-4"><a class="font-semibold hover:underline" href="{{ route('employees.show', ['employee' => $contract->employee_id, 'tab' => 'contracts']) }}">{{ $contract->employee->name }}</a><p class="mt-1 text-xs text-slate-500">{{ $contract->employee->code }} · {{ $contract->employee->branch?->name }}{{ $contract->employee->is_active ? '' : ' · đã nghỉ' }}</p></td>
<td class="min-w-60 px-4 py-4"><p>{{ $contract->typeLabel() }}</p><p class="mt-1 text-xs text-slate-500">{{ $contract->position_title ?: 'Chưa khai báo chức danh' }}</p></td>
@foreach(['drafted_on', 'signed_on', 'starts_on'] as $field)<td class="whitespace-nowrap px-4 py-4">{{ $contract->$field?->format('d/m/Y') ?? '—' }}</td>@endforeach
<td class="whitespace-nowrap px-4 py-4 {{ !$contract->ends_on ? 'text-slate-500' : '' }}">{{ $contract->ends_on?->format('d/m/Y') ?? 'Không thời hạn' }}</td>
<td class="whitespace-nowrap px-4 py-4 text-right">{{ number_format((float)$contract->base_salary, 0, ',', '.') }}</td>
<td class="px-4 py-4"><span class="badge whitespace-nowrap {{ match($contract->statusKey()) {'terminated', 'scheduled' => 'badge-neutral', 'expired' => 'badge-danger', 'expiring' => 'badge-warning', default => 'badge-success'} }}">{{ $contract->statusLabel() }}</span>@if($contract->terminated_on)<p class="mt-1 whitespace-nowrap text-xs text-slate-500">chấm dứt {{ $contract->terminated_on->format('d/m/Y') }}</p>@endif</td>
<td class="px-4 py-4"><button type="button" class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg bg-indigo-50 px-3 py-2 font-semibold text-indigo-800 hover:bg-indigo-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-700 dark:bg-indigo-950 dark:text-indigo-200" onclick="openModal('contract-files-{{ $contract->id }}')"><i class="bi bi-folder2-open" aria-hidden="true"></i> {{ ($contract->files->count() ?: ($contract->file_path ? 1 : 0)) ? ($contract->files->count() ?: 1).' file' : 'Chưa có' }}</button></td>
<td class="px-4 py-4"><div class="flex items-center gap-2"><button type="button" class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg bg-blue-50 px-3 py-2 font-semibold text-blue-800 hover:bg-blue-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-700 dark:bg-blue-950 dark:text-blue-200" onclick="openContractDocument('contract-document-{{ $contract->id }}')"><i class="bi bi-file-earmark-text" aria-hidden="true"></i> Văn bản</button>@can('manage-employee-contracts')<button class="inline-flex items-center gap-1.5 rounded-lg bg-amber-50 px-3 py-2 font-semibold text-amber-800 hover:bg-amber-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-700 dark:bg-amber-950 dark:text-amber-200" type="button" onclick="openModal('contract-{{ $contract->id }}')"><i class="bi bi-pencil-square" aria-hidden="true"></i> Sửa</button>@if(in_array($contract->statusKey(), ['active', 'expiring']))<button class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg bg-orange-50 px-3 py-2 font-semibold text-orange-800 hover:bg-orange-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-orange-700 dark:bg-orange-950 dark:text-orange-200" type="button" onclick="openModal('terminate-contract-{{ $contract->id }}')"><i class="bi bi-stop-circle" aria-hidden="true"></i> Chấm dứt</button>@endif<button class="inline-flex items-center justify-center rounded-lg bg-rose-50 px-3 py-2 font-semibold text-rose-700 hover:bg-rose-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-700 dark:bg-rose-950 dark:text-rose-200" type="button" onclick="openModal('archive-contract-{{ $contract->id }}')" aria-label="Lưu trữ hợp đồng {{ $contract->number }}" title="Lưu trữ hợp đồng"><i class="bi bi-archive" aria-hidden="true"></i></button>@endcan</div></td>
</tr>
@empty<tr><td colspan="11" class="p-10 text-center text-slate-500">Chưa có hợp đồng phù hợp trong phạm vi được cấp quyền.</td></tr>@endforelse
</tbody></table></div>
@endif
<div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 p-4 dark:border-slate-700"><div>{{ $contracts->links() }}</div><a class="btn-secondary" href="{{ route('hr-contracts.export', request()->only(['search', 'status', 'employee_id', 'branch_id'])) }}"><i class="bi bi-download" aria-hidden="true"></i> Xuất Excel</a></div>
</div>
@endsection
@push('modals')
@include('hr-contracts.partials.preview-viewer')
@foreach($contracts as $contract)
@include('hr-contracts.partials.detail-modals')
@endforeach
@can('manage-employee-contracts')
@include('hr-contracts.partials.form-modal', ['contract' => null, 'modalId' => 'create-contract', 'modalTitle' => 'Lập hợp đồng'])
@include('hr.partials.modal-start', ['modalId' => 'import-contracts', 'modalTitle' => 'Nhập hợp đồng từ file'])
<form method="POST" action="{{ route('hr-contracts.import') }}" enctype="multipart/form-data" class="pcrm-modal-form">@csrf<input type="hidden" name="_modal" value="import-contracts"><div class="pcrm-modal-body space-y-4" data-modal-body>@include('hr.partials.errors', ['modalId' => 'import-contracts'])<p class="text-sm">Nhập CSV hoặc Excel theo file mẫu, tối đa 500 dòng. Ngày dùng định dạng YYYY-MM-DD, lương nhập số đồng. Toàn bộ file được kiểm tra trước khi hoàn tất; có lỗi thì không lưu dòng nào.</p><a class="btn-secondary" href="{{ route('hr-contracts.import-template') }}">Tải file mẫu CSV</a><p class="text-xs text-slate-500">Loại hợp đồng: {{ implode(', ', array_keys(\App\Models\EmployeeContract::TYPES)) }}</p><label class="form-label" for="contracts-import-file">File CSV / XLSX · tối đa 5 MB</label><input class="form-input" id="contracts-import-file" type="file" name="file" required accept=".csv,.xlsx"></div><footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('import-contracts')">Hủy</button><button type="submit" class="btn-primary">Nhập hợp đồng</button></footer></form>
@include('hr.partials.modal-end')
@endcan
@endpush
@include('hr.partials.modal-script')
@include('hr-contracts.partials.form-script')
@include('hr-contracts.partials.document-print-script')
@push('scripts')
@foreach(['doc-zoom', 'doc-discard-guard', 'contract-editor-history', 'contract-editor-blocks', 'contract-editor-table', 'contract-editor-paste', 'contract-doc-editor', 'contract-document'] as $script)
<script src="{{ asset('js/'.$script.'.js') }}?v={{ filemtime(public_path('js/'.$script.'.js')) }}"></script>
@endforeach
@endpush
