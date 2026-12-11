@extends(request()->boolean('drawer') ? 'layouts.employee-drawer' : 'layouts.admin')
@section('title', $employee->name.' · Hồ sơ Nhân Sự')
@section('page-title', $employee->name)
@section('page-subtitle', $employee->code.' · '.($employee->branch?->name ?? '').' · '.($employee->is_active ? 'Đang làm việc' : 'Đã nghỉ việc'))
@section('breadcrumb', 'Nhân sự / Hồ sơ Nhân Sự / Chi tiết')
@section('page-actions')
@can('access-hr')
<a class="btn-secondary" href="{{ route('employees.index') }}">Danh sách hồ sơ</a>
@canany(['edit-employees', 'edit-hr-profiles'])
<a class="btn-primary" href="{{ route('employees.index', ['search' => $employee->code, 'edit' => $employee->id]) }}">Cập nhật hồ sơ</a>
@endcanany
@endcan
@endsection
@section('content')
@include('employees.partials.new-account')
<nav class="card mb-5 flex gap-1 overflow-x-auto p-2" aria-label="Các phần trong hồ sơ">
@foreach(['information' => ['Thông tin', 'bi-person'], 'contracts' => ['Hợp đồng', 'bi-file-earmark-text'], 'files' => ['Tài liệu hồ sơ', 'bi-folder2-open'], 'attendance' => ['Chấm công', 'bi-calendar-check'], 'performance' => ['Thưởng / Phạt', 'bi-award']] as $key => [$label, $icon])
@if(($key !== 'contracts' || auth()->user()->can('view-employee-contracts')) && ($key !== 'files' || $canSensitive))
<a class="{{ $tab === $key ? 'btn-primary' : 'btn-ghost' }} shrink-0 whitespace-nowrap" href="{{ route('employees.show', ['employee' => $employee, 'tab' => $key, 'drawer' => request()->boolean('drawer') ? 1 : null]) }}" @if($tab === $key) aria-current="page" @endif><i class="bi {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
@endif
@endforeach
</nav>
@if($tab === 'information')
@include('employees.partials.information')
@elseif($tab === 'performance')
@include('employees.partials.performance')
@elseif($tab === 'contracts')
<section class="card p-5">
<div class="mb-5 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4 dark:border-slate-700"><div class="flex items-center gap-3"><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-slate-700 dark:text-pcrm-200"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></span><div><h2 class="font-bold">Hợp đồng của {{ $employee->name }}</h2><p class="mt-1 text-xs text-slate-500">Theo dõi thời hạn và tình trạng hợp đồng.</p></div></div>@can('access-hr')<a class="btn-secondary" href="{{ route('hr-contracts.index', ['employee_id' => $employee->id]) }}"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Mở Sổ hợp đồng</a>@endcan</div>
<div class="space-y-3">
@forelse($employee->contracts as $contract)
<div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 p-4 dark:border-slate-700">
<div><p class="font-semibold">{{ $contract->number }} · {{ $contract->typeLabel() }}</p><p class="mt-1 text-sm text-slate-500">{{ $contract->starts_on?->format('d/m/Y') }} → {{ $contract->ends_on?->format('d/m/Y') ?? 'Không xác định thời hạn' }}</p></div>
<span class="badge {{ in_array($contract->statusKey(), ['expired', 'terminated']) ? 'badge-neutral' : 'badge-success' }}">{{ $contract->statusLabel() }}</span><p class="text-sm">Lương HĐ: {{ number_format((float)$contract->base_salary, 0, ',', '.') }} đ/tháng</p>
@if($contract->file_path)<a class="btn-secondary" href="{{ route('hr-contracts.download', $contract) }}">Tải hợp đồng</a>@endif
</div>
@empty<p class="text-sm text-slate-500">Chưa có hợp đồng.</p>@endforelse
</div>
</section>
@elseif($tab === 'files')
<section class="card p-5">
<div class="mb-5 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4 dark:border-slate-700"><div class="flex items-center gap-3"><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-slate-700 dark:text-pcrm-200"><i class="bi bi-folder2-open" aria-hidden="true"></i></span><div><h2 class="font-bold">Tài liệu hồ sơ</h2><p class="mt-1 text-xs text-slate-500">Giấy tờ cần có và các tệp đã lưu.</p></div></div>@can('edit-hr-profiles')<button class="btn-primary" onclick="openModal('files-{{ $employee->id }}')"><i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm tài liệu</button>@endcan</div>
@if($documentChecklist)
@php($checkUi = ['ok' => ['Đã đủ', 'bi-check-circle-fill', 'text-emerald-700 bg-emerald-50 dark:bg-emerald-950 dark:text-emerald-300'], 'missing' => ['Thiếu', 'bi-x-circle-fill', 'text-rose-700 bg-rose-50 dark:bg-rose-950 dark:text-rose-300'], 'expired' => ['Hết hạn', 'bi-exclamation-circle-fill', 'text-amber-800 bg-amber-50 dark:bg-amber-950 dark:text-amber-300'], 'not_applicable' => ['Không áp dụng', 'bi-dash-circle', 'text-slate-600 bg-slate-100 dark:bg-slate-700 dark:text-slate-300'], 'waived' => ['Được miễn', 'bi-shield-check', 'text-sky-700 bg-sky-50 dark:bg-sky-950 dark:text-sky-300']])
<div class="mb-5 overflow-hidden rounded-2xl border border-slate-200 dark:border-slate-700" aria-label="Checklist giấy tờ">
    <div class="flex flex-wrap items-center justify-between gap-4 bg-pcrm-800 px-5 py-4 text-white">
        <div class="flex items-center gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/15"><i class="bi bi-list-check text-lg" aria-hidden="true"></i></span><div><h3 class="text-sm font-bold">Checklist giấy tờ</h3><p class="mt-1 text-xs text-white/75">{{ $documentChecklist['ok'] }}/{{ $documentChecklist['applicable'] }} loại bắt buộc đã hoàn thiện</p></div></div>
        <div class="w-32"><div class="mb-1.5 flex items-center justify-between text-xs"><span class="text-white/75">Hoàn thiện</span><span class="font-bold tabular-nums">{{ $documentChecklist['percent'] }}%</span></div><div class="h-1.5 overflow-hidden rounded-full bg-white/20" role="progressbar" aria-label="Tiến độ giấy tờ bắt buộc" aria-valuenow="{{ $documentChecklist['percent'] }}" aria-valuemin="0" aria-valuemax="100"><div class="h-full rounded-full bg-white" style="width: {{ $documentChecklist['percent'] }}%"></div></div></div>
    </div>
    <ul class="grid gap-2 bg-slate-50 p-4 dark:bg-slate-900/40 sm:grid-cols-2">
        @foreach($documentChecklist['rows'] as $r)
        <li class="flex min-w-0 items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-3 py-3 dark:border-slate-700 dark:bg-slate-800">
            <span class="flex min-w-0 items-center gap-3"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500 dark:bg-slate-700 dark:text-slate-300"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></span><span class="min-w-0"><span class="block break-words text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $r['type']->name }}</span><span class="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">{{ $r['type']->is_required ? 'Bắt buộc' : 'Không bắt buộc' }}</span></span></span>
            <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1.5 text-xs font-semibold {{ $checkUi[$r['status']][2] }}"><i class="bi {{ $checkUi[$r['status']][1] }}" aria-hidden="true"></i>{{ $checkUi[$r['status']][0] }}</span>
        </li>
        @endforeach
    </ul>
</div>
@endif
<ul class="space-y-3">@forelse($employee->hrFiles as $file)<li><a class="text-pcrm-600 underline dark:text-pcrm-300" href="{{ route('hr-files.download', $file) }}">{{ $file->label }}</a></li>@empty<li class="text-sm text-slate-500">Chưa có tài liệu hồ sơ.</li>@endforelse</ul>
</section>
@elseif($tab === 'attendance')
<section class="card overflow-hidden">
<div class="flex items-center gap-3 border-b border-slate-100 p-5 dark:border-slate-700"><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-slate-700 dark:text-pcrm-200"><i class="bi bi-calendar-check" aria-hidden="true"></i></span><div><h2 class="font-bold">Lịch sử chấm công</h2><p class="mt-1 text-xs text-slate-500">Ca làm và thời gian vào, ra của nhân viên.</p></div></div>
<div class="overflow-x-auto"><table class="table-base"><thead><tr><x-th-sort column="work_date" label="Ngày" /><x-th-sort column="shift" label="Ca làm" /><x-th-sort column="check_in_at" label="Vào ca" /><x-th-sort column="check_out_at" label="Ra ca" /><x-th-sort column="late_minutes" label="Đi trễ" /><x-th-sort column="early_minutes" label="Về sớm" /></tr></thead><tbody>
@forelse($attendanceLogs as $log)
<tr><td class="table-td">{{ $log->work_date?->format('d/m/Y') }}</td><td class="table-td">{{ $log->shiftSchedule?->shift?->name ?? '—' }}</td><td class="table-td">{{ $log->check_in_at?->format('H:i') ?? '—' }}</td><td class="table-td">{{ $log->check_out_at?->format('H:i') ?? '—' }}</td><td class="table-td">{{ $log->late_minutes }} phút</td><td class="table-td">{{ $log->early_minutes }} phút</td></tr>
@empty<tr><td colspan="6" class="table-td py-8 text-center text-slate-500">Chưa có dữ liệu chấm công.</td></tr>@endforelse
</tbody></table></div>
@if($attendanceLogs->hasPages())<div class="card-footer">{{ $attendanceLogs->links() }}</div>@endif
</section>
@endif
@endsection
@push('modals')
@if($tab === 'files' && auth()->user()->can('edit-hr-profiles'))
@include('hr-profiles.partials.files-modal', ['modalId' => 'files-'.$employee->id, 'modalTitle' => 'Tài liệu hồ sơ · '.$employee->name])
@endif
@endpush
@push('scripts')
@if($errors->any() && old('_modal'))
<script>document.addEventListener('DOMContentLoaded', function () { const id = @json(old('_modal')); if (document.getElementById(id)) openModal(id); });</script>
@endif
@endpush
