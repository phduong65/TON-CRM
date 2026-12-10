@extends('layouts.admin')

@section('title', 'Cơ cấu nhân sự '.$sheet->periodLabel())
@section('page-title', 'Cơ cấu nhân sự '.$sheet->periodLabel())
@section('page-subtitle', ($sheet->branch?->name ?? '').' · '.$sheet->statusLabel())
@section('breadcrumb', 'Nhân sự / Cơ cấu nhân sự / '.$sheet->periodLabel())

@section('page-actions')
<a class="btn-secondary" href="{{ route('payroll-staffing.index', ['branch' => $sheet->branch_id]) }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Danh sách</a>
@if($canEdit)
<button type="button" class="btn-secondary" onclick="openModal('add-staffing-employee')"><i class="bi bi-person-plus" aria-hidden="true"></i> Thêm nhân viên</button>
<form method="POST" action="{{ route('payroll-staffing.sync', $sheet) }}" class="inline" onsubmit="return confirm('Đồng bộ lại từ hợp đồng? Dòng đã sửa tay được giữ nguyên.')">@csrf
    <button class="btn-secondary" type="submit"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Đồng bộ từ hợp đồng</button></form>
@endif
@if($canExport)
<a class="btn-secondary" href="{{ route('payroll-staffing.export', $sheet) }}"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i> Xuất Excel</a>
@endif
@if($sheet->isDraft() && $canApprove)
<button type="button" class="btn-primary" onclick="openModal('approve-staffing-sheet')"><i class="bi bi-check2-circle" aria-hidden="true"></i> Duyệt cơ cấu</button>
@elseif($sheet->isApproved() && $canApprove)
<button type="button" class="btn-secondary" onclick="openModal('reopen-staffing-sheet')"><i class="bi bi-unlock" aria-hidden="true"></i> Mở lại</button>
@endif
@if($canDelete)
<button type="button" class="btn-ghost text-red-600" onclick="openModal('delete-staffing-sheet')"><i class="bi bi-trash" aria-hidden="true"></i> Xoá bản nháp</button>
@endif
@endsection

@section('content')
@php
    $money = fn ($v) => number_format((float) $v, 0, ',', '.');
    $contractTypes = \App\Models\EmployeeContract::TYPES;
    $blocking = \App\Models\PayrollStaffingLine::BLOCKING_WARNINGS;
@endphp

@if($errors->has('sheet'))
<div class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200" role="alert">{{ $errors->first('sheet') }}</div>
@endif

@if($sheet->isApproved())
<div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-100" role="status">
    <i class="bi bi-lock" aria-hidden="true"></i> Đã duyệt{{ $sheet->approver ? ' bởi '.$sheet->approver->name : '' }}{{ $sheet->approved_at ? ' lúc '.$sheet->approved_at->format('d/m/Y H:i') : '' }}. Bản này chỉ đọc.
</div>
@elseif($sheet->last_reopen_reason)
<div class="mb-4 rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm dark:border-slate-700 dark:bg-slate-900" role="status">
    Đã mở lại {{ $sheet->reopened_count }} lần. Lý do gần nhất: {{ $sheet->last_reopen_reason }}
</div>
@endif

@php
    $unverifiedCount = count($unverified ?? []);
    $dataWarningCount = count($missing) + collect($warningSummary)->keys()->filter(fn ($warning) => ! str_starts_with($warning, 'missing_parameter:'))->count();
@endphp
@if($unverifiedCount > 0 || $dataWarningCount > 0)
<details class="mb-4 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <summary class="flex cursor-pointer list-none flex-wrap items-center gap-4 bg-slate-900 px-4 py-4 text-white hover:bg-slate-800 sm:px-5">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/10 text-amber-300"><i class="bi bi-shield-exclamation text-lg" aria-hidden="true"></i></span>
        <span class="min-w-0 flex-1"><span class="block text-sm font-bold">Trung tâm kiểm tra</span><span class="mt-1 block text-xs text-slate-300">Những thông tin cần rà soát trong kỳ lương</span></span>
        <span class="flex flex-wrap items-center gap-2">
            @if($unverifiedCount > 0)<span class="rounded-lg bg-white/10 px-3 py-1.5 text-xs font-medium"><strong class="mr-1 text-amber-300">{{ $unverifiedCount }}</strong> tham số chờ xác nhận</span>@endif
            @if($dataWarningCount > 0)<span class="rounded-lg bg-white/10 px-3 py-1.5 text-xs font-medium"><strong class="mr-1 text-amber-300">{{ $dataWarningCount }}</strong> loại cảnh báo dữ liệu</span>@endif
        </span>
        <span class="inline-flex items-center gap-2 rounded-lg border border-white/20 px-3 py-2 text-xs font-semibold">Xem chi tiết <i class="bi bi-chevron-down" aria-hidden="true"></i></span>
    </summary>
    <div class="bg-slate-50 p-4 dark:bg-slate-900/40 sm:p-5">
        @include('payroll.partials.unverified-banner')

@if($dataWarningCount > 0)
<div class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800 sm:p-5" data-staffing-warnings>
    <div class="flex items-start gap-3">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-100"><i class="bi bi-exclamation-triangle text-lg" aria-hidden="true"></i></span>
        <div><h2 class="text-sm font-bold text-slate-900 dark:text-white">Cần kiểm tra trước khi dùng số liệu ước tính</h2><p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">Các dữ liệu dưới đây có thể ảnh hưởng đến kết quả tính chi phí nhân sự.</p></div>
    </div>
    <ul class="mt-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
        @foreach($missing as $key)
        <li class="flex items-start gap-2 rounded-xl bg-amber-50 px-3 py-2.5 text-xs leading-relaxed text-amber-900 dark:bg-amber-950/40 dark:text-amber-100"><i class="bi bi-exclamation-circle mt-0.5 shrink-0" aria-hidden="true"></i><span>Chưa có tham số "{{ config('payroll.parameters', [])[$key]['label'] ?? $key }}" tại ngày đầu kỳ {{ $sheet->period_start->format('d/m/Y') }}.</span></li>
        @endforeach
        @foreach($warningSummary as $warning => $count)
            @continue(str_starts_with($warning, 'missing_parameter:'))
        <li class="flex items-start justify-between gap-3 rounded-xl bg-amber-50 px-3 py-2.5 text-xs leading-relaxed text-amber-900 dark:bg-amber-950/40 dark:text-amber-100"><span>{{ \App\Models\PayrollStaffingLine::warningLabel($warning) }}</span><span class="shrink-0 rounded-md bg-amber-100 px-2 py-0.5 font-semibold text-amber-900 dark:bg-amber-900 dark:text-amber-100">{{ $count }} dòng</span></li>
        @endforeach
    </ul>
</div>
@endif
    </div>
</details>
@endif

<section class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Tổng quan cơ cấu">
    <div class="rounded-2xl bg-pcrm-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Số nhân viên</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-people" aria-hidden="true"></i></span></div><p class="mt-2 text-2xl font-bold tabular-nums">{{ number_format($lines->count()) }}</p><p class="mt-1 text-xs text-white/85">Trong cơ cấu tháng</p></div>
    <div class="rounded-2xl bg-slate-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Thu nhập theo hợp đồng</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-wallet2" aria-hidden="true"></i></span></div><p class="mt-2 text-2xl font-bold tabular-nums">{{ $money($totals['gross']) }} <span class="text-xs font-medium text-white/80">đ</span></p><p class="mt-1 text-xs text-white/85">Tổng thu nhập ước tính</p></div>
    <div class="rounded-2xl bg-emerald-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Chi phí dự kiến</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-calculator" aria-hidden="true"></i></span></div><p class="mt-2 text-2xl font-bold tabular-nums">{{ $money($totals['cost']) }} <span class="text-xs font-medium text-white/80">đ</span></p><p class="mt-1 text-xs text-white/85" @if($totals['costMissing'] > 0) data-cost-missing @endif>{{ $totals['costMissing'] > 0 ? 'Chưa gồm '.$totals['costMissing'].' dòng thiếu dữ liệu' : 'Gồm chi phí doanh nghiệp đóng' }}</p></div>
    <div class="rounded-2xl bg-amber-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Hạn chốt</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-calendar-event" aria-hidden="true"></i></span></div><p class="mt-2 text-2xl font-bold tabular-nums">{{ $sheet->due_on?->format('d/m/Y') ?? '—' }}</p><p class="mt-1 text-xs text-white/85">Thời hạn của cơ cấu</p></div>
</section>
<p class="mb-4 text-xs leading-relaxed text-slate-500 dark:text-slate-400">Số ước tính theo giả định đủ công. Tham số theo luật lấy tại ngày đầu kỳ. Chi phí dự kiến gồm thu nhập theo hợp đồng cộng phần bảo hiểm và kinh phí công đoàn doanh nghiệp đóng.</p>
@include('payroll-staffing.partials.guide')

<div id="staffing-grid-card" class="card overflow-hidden bg-white dark:bg-slate-800">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-2 text-sm dark:border-slate-700">
        <div><h2 class="text-base font-bold text-slate-900 dark:text-white">Chi tiết nhân sự</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ number_format($lines->count()) }} nhân viên · {{ $sheet->branch?->name }} · {{ $sheet->periodLabel() }}</p></div>
        <div class="flex flex-wrap items-center gap-2">
            <div class="relative">
                <button type="button" class="btn-secondary" id="staffing-cols-btn" aria-haspopup="true" aria-expanded="false"><i class="bi bi-layout-three-columns" aria-hidden="true"></i> Cột hiển thị</button>
                <div id="staffing-cols-menu" class="absolute right-0 z-20 mt-1 hidden max-h-72 w-64 overflow-auto rounded-lg border border-slate-200 bg-white p-2 text-sm shadow-lg dark:border-slate-700 dark:bg-slate-800">
                    @foreach(['team' => 'Bộ phận', 'position' => 'Chức danh', 'ctype' => 'Loại hợp đồng', 'insured' => 'Lương đóng BH'] + collect($columns)->mapWithKeys(fn ($n, $c) => ['a_'.$c => $n])->all() + ['cost' => 'Chi phí dự kiến'] as $key => $label)
                    <label class="flex items-center gap-2 px-1 py-1"><input type="checkbox" data-col-toggle="{{ $key }}" checked>{{ $label }}</label>
                    @endforeach
                </div>
            </div>
            <button type="button" class="btn-secondary" id="staffing-fullscreen-btn" aria-haspopup="dialog"><i class="bi bi-arrows-fullscreen" aria-hidden="true"></i> Toàn màn hình</button>
            <button type="button" class="btn-secondary hidden" id="staffing-fullscreen-close" aria-label="Đóng chế độ toàn màn hình"><i class="bi bi-x-lg" aria-hidden="true"></i> Đóng</button>
        </div>
    </div>
    <div id="staffing-grid-scroll" class="max-h-[70dvh] overflow-auto">
        <table class="w-full min-w-[960px] text-sm" id="staffing-grid">
            <thead class="sticky top-0 z-10 bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900">
                <tr>
                    <th class="px-3 py-2">STT</th><th class="px-3 py-2">Mã</th><th class="px-3 py-2">Họ tên</th>
                    <th class="px-3 py-2" data-col="team">Bộ phận</th><th class="px-3 py-2" data-col="position">Chức danh</th><th class="px-3 py-2" data-col="ctype">Loại HĐ</th>
                    <th class="px-3 py-2 text-right">Tổng thu nhập theo HĐ</th><th class="px-3 py-2 text-right" data-col="insured">Lương đóng BH</th>
                    @foreach($columns as $code => $name)<th class="px-3 py-2 text-right" data-col="a_{{ $code }}">{{ $name }}</th>@endforeach
                    <th class="px-3 py-2 text-right" data-col="cost">Chi phí dự kiến</th>
                    <th class="px-3 py-2"><span class="sr-only">Cảnh báo và thao tác</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse($lines as $i => $line)
                @php($byCode = collect($line->allowances ?? [])->groupBy('code')->map(fn ($g) => $g->sum('amount')))
                @php($warns = collect($line->warnings ?? []))
                <tr class="{{ $warns->contains(fn ($w) => in_array(\App\Models\PayrollStaffingLine::warningCode($w), $blocking, true)) ? 'bg-red-50/60 dark:bg-red-950/30' : '' }}">
                    <td class="px-3 py-2 tabular-nums">{{ $i + 1 }}</td>
                    <td class="px-3 py-2 font-medium">{{ $line->employee?->code }}</td>
                    <td class="px-3 py-2">{{ $line->employee?->name }}@if($line->employee?->trashed()) <span class="badge badge-neutral">Đã xoá</span>@endif @if($line->is_manual_edited)<span class="badge badge-info" title="Dòng đã được chỉnh tay hoặc thêm tay">Chỉnh tay</span>@endif</td>
                    <td class="px-3 py-2" data-col="team">{{ $line->team_name }}</td>
                    <td class="px-3 py-2" data-col="position">{{ $line->position_title }}</td>
                    <td class="px-3 py-2 text-xs" data-col="ctype">{{ $contractTypes[$line->contract_type] ?? ($line->contract_type ?: '—') }}@if($line->pay_basis === 'hourly') <span class="badge badge-info">Theo giờ</span>@endif</td>
                    <td class="px-3 py-2 text-right tabular-nums">{{ $money($line->estimated_gross) }}</td>
                    <td class="px-3 py-2 text-right tabular-nums" data-col="insured">@if($line->is_insured){{ $money($line->insured_salary) }}@else<span class="text-xs text-slate-500">Không đóng</span>@endif</td>
                    @foreach($columns as $code => $name)<td class="px-3 py-2 text-right tabular-nums" data-col="a_{{ $code }}">{{ $byCode->has($code) ? $money($byCode[$code]) : '' }}</td>@endforeach
                    <td class="px-3 py-2 text-right tabular-nums" data-col="cost">{{ $line->estimated_employer_cost === null ? '—' : $money($line->estimated_employer_cost) }}</td>
                    <td class="whitespace-nowrap px-3 py-2 text-right">
                        @if($warns->isNotEmpty())
                        <span class="mr-1 inline-flex h-9 min-w-9 items-center justify-center gap-1 rounded-lg border border-amber-200 bg-amber-50 px-2 text-xs font-semibold text-amber-700 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-300" title="{{ $warns->map(fn ($w) => \App\Models\PayrollStaffingLine::warningLabel($w))->implode(' | ') }}"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i>{{ $warns->count() }}<span class="sr-only"> cảnh báo: {{ $warns->map(fn ($w) => \App\Models\PayrollStaffingLine::warningLabel($w))->implode('; ') }}</span></span>
                        @endif
                        @if($canEdit)
                        <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-pcrm-700 hover:border-pcrm-300 hover:bg-pcrm-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200" title="Sửa dòng cơ cấu" data-action="{{ route('payroll-staffing-lines.update', $line) }}"
                            data-line="{{ json_encode(['id' => $line->id, 'employee' => ($line->employee?->code.' · '.$line->employee?->name), 'pay_basis' => $line->pay_basis, 'base_salary' => (int) $line->base_salary,
                                'performance_salary' => (int) $line->performance_salary, 'hourly_rate' => $line->hourly_rate !== null ? (int) $line->hourly_rate : '', 'insured_salary' => (int) $line->insured_salary,
                                'is_insured' => (bool) $line->is_insured, 'pit_method' => $line->pit_method, 'has_commitment_08' => (bool) $line->has_commitment_08, 'dependents_count' => (int) $line->dependents_count,
                                'note' => $line->note, 'allowances' => $byCode->map(fn ($a) => (int) $a)->all()], JSON_UNESCAPED_UNICODE) }}"
                            onclick="openEditStaffingLine(this)" aria-label="Sửa {{ $line->employee?->name }}"><i class="bi bi-pencil" aria-hidden="true"></i></button>
                        <button type="button" class="ml-1 inline-flex h-9 w-9 items-center justify-center rounded-lg border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 dark:border-rose-900 dark:bg-slate-800 dark:text-rose-400" title="Bỏ nhân viên khỏi cơ cấu" data-name="{{ $line->employee?->name }}" data-action="{{ route('payroll-staffing-lines.destroy', $line) }}"
                            onclick="openDeleteStaffingLine(this)" aria-label="Bỏ {{ $line->employee?->name }} khỏi cơ cấu"><i class="bi bi-person-dash" aria-hidden="true"></i></button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ 9 + count($columns) }}" class="px-4 py-8 text-center text-slate-500">Cơ cấu chưa có nhân viên nào.@if($canEdit) Hãy đồng bộ từ hợp đồng hoặc thêm nhân viên.@endif</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
<div id="staffing-fullscreen-overlay" class="inset-0 z-[900] hidden items-center justify-center bg-slate-950/70 p-2 sm:p-5" style="position: fixed" role="dialog" aria-modal="true" aria-label="Bảng chi tiết nhân sự toàn màn hình"></div>

@if($canEdit)
@include('payroll-staffing.partials.add-employee-modal')
@include('payroll-staffing.partials.line-edit-modal')
@include('payroll-staffing.partials.line-delete-modal')
@endif
@if($canDelete)
@include('payroll-staffing.partials.delete-modal')
@endif
@if($sheet->isDraft() && $canApprove)
@include('payroll-staffing.partials.approve-modal')
@endif
@if($sheet->isApproved() && $canApprove)
@include('payroll-staffing.partials.reopen-modal')
@endif
@include('hr.partials.modal-script')

@push('scripts')
<script>
(function () {
    // Tuỳ chọn hiển thị cột và toàn màn hình chỉ là sở thích giao diện của trình duyệt, không phải nghiệp vụ.
    const storeKey = 'pcrm.staffing.hiddenCols';
    const grid = document.getElementById('staffing-grid');
    const toggles = document.querySelectorAll('[data-col-toggle]');
    let hidden = [];
    try { hidden = JSON.parse(localStorage.getItem(storeKey) || '[]'); } catch (e) { hidden = []; }
    function apply() {
        toggles.forEach(function (t) {
            const off = hidden.indexOf(t.dataset.colToggle) !== -1;
            t.checked = !off;
            grid.querySelectorAll('[data-col="' + t.dataset.colToggle + '"]').forEach(function (cell) { cell.classList.toggle('hidden', off); });
        });
    }
    toggles.forEach(function (t) {
        t.addEventListener('change', function () {
            hidden = hidden.filter(function (k) { return k !== t.dataset.colToggle; });
            if (!t.checked) hidden.push(t.dataset.colToggle);
            try { localStorage.setItem(storeKey, JSON.stringify(hidden)); } catch (e) {}
            apply();
        });
    });
    apply();

    const btn = document.getElementById('staffing-cols-btn');
    const menu = document.getElementById('staffing-cols-menu');
    btn.addEventListener('click', function () {
        const open = menu.classList.toggle('hidden') === false;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', function (e) {
        if (!menu.contains(e.target) && !btn.contains(e.target)) { menu.classList.add('hidden'); btn.setAttribute('aria-expanded', 'false'); }
    });

    const fullscreenButton = document.getElementById('staffing-fullscreen-btn');
    const closeButton = document.getElementById('staffing-fullscreen-close');
    const overlay = document.getElementById('staffing-fullscreen-overlay');
    const card = document.getElementById('staffing-grid-card');
    const scrollArea = document.getElementById('staffing-grid-scroll');
    const placeholder = document.createComment('staffing-grid');
    let previousOverflow = '';
    document.body.appendChild(overlay);
    function closeGridPopup() {
        if (overlay.classList.contains('hidden')) return;
        placeholder.replaceWith(card);
        card.classList.remove('flex', 'h-full', 'w-full', 'flex-col');
        scrollArea.classList.remove('min-h-0', 'flex-1');
        scrollArea.classList.add('max-h-[70dvh]');
        overlay.classList.add('hidden');
        overlay.classList.remove('flex');
        fullscreenButton.classList.remove('hidden');
        closeButton.classList.add('hidden');
        document.body.style.overflow = previousOverflow;
        fullscreenButton.focus();
    }
    fullscreenButton.addEventListener('click', function () {
        card.before(placeholder);
        overlay.appendChild(card);
        card.classList.add('flex', 'h-full', 'w-full', 'flex-col');
        scrollArea.classList.remove('max-h-[70dvh]');
        scrollArea.classList.add('min-h-0', 'flex-1');
        fullscreenButton.classList.add('hidden');
        closeButton.classList.remove('hidden');
        overlay.classList.remove('hidden');
        overlay.classList.add('flex');
        previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        closeButton.focus();
    });
    closeButton.addEventListener('click', closeGridPopup);
    overlay.addEventListener('click', function (event) { if (event.target === overlay) closeGridPopup(); });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !document.querySelector('[data-pcrm-modal="ready"]:not(.hidden)')) closeGridPopup();
    });
})();

function openEditStaffingLine(button) {
    const line = JSON.parse(button.dataset.line);
    const id = 'edit-staffing-line';
    const form = document.getElementById(id + '-form');
    form.action = button.dataset.action;
    document.getElementById(id + '-id').value = line.id;
    document.getElementById(id + '-employee').textContent = line.employee;
    ['pay_basis', 'base_salary', 'performance_salary', 'hourly_rate', 'insured_salary', 'pit_method', 'dependents_count', 'note'].forEach(function (name) {
        document.getElementById(id + '-' + name).value = line[name] === null || line[name] === undefined ? '' : line[name];
    });
    document.getElementById(id + '-is_insured').checked = !!line.is_insured;
    document.getElementById(id + '-has_commitment_08').checked = !!line.has_commitment_08;
    form.querySelectorAll('[data-allowance]').forEach(function (input) {
        const value = line.allowances[input.dataset.allowance];
        input.value = value ? value : '';
    });
    openModal(id);
}

function openDeleteStaffingLine(button) {
    document.getElementById('delete-staffing-line-form').action = button.dataset.action;
    document.getElementById('delete-staffing-line-name').textContent = button.dataset.name;
    openModal('delete-staffing-line');
}
</script>
@endpush
@endsection
