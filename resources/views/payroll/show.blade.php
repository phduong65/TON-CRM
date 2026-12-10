@extends('layouts.admin')

@section('title', 'Bảng lương '.$period->periodLabel())
@section('page-title', 'Bảng lương '.$period->periodLabel())
@section('page-subtitle', ($period->branch?->name ?? '').' · '.$period->statusLabel())
@section('breadcrumb', 'Nhân sự / Bảng lương / '.$period->periodLabel())

@section('page-actions')
<a class="btn-secondary" href="{{ route('payroll.index', ['branch' => $period->branch_id]) }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Danh sách</a>
@if($canCalculate)
<form method="POST" action="{{ route('payroll.calculate', $period) }}" class="inline" onsubmit="return confirm('Tính lại toàn bộ bảng lương? Số nhập tay và ghi đè được giữ nguyên.')">@csrf
    <button class="btn-secondary" type="submit"><i class="bi bi-calculator" aria-hidden="true"></i> {{ $period->calculated_at ? 'Tính lại' : 'Tính lương' }}</button></form>
<a class="btn-secondary" href="{{ route('payroll.import-template', $period) }}"><i class="bi bi-file-earmark-arrow-down" aria-hidden="true"></i> Mẫu nhập</a>
<button type="button" class="btn-secondary" onclick="openModal('import-payroll')"><i class="bi bi-upload" aria-hidden="true"></i> Nhập Excel</button>
@endif
@if($canExport)<a class="btn-secondary" href="{{ route('payroll.export', $period) }}"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i> Xuất Excel</a>@endif
<a class="btn-secondary" href="{{ route('payroll.print', $period) }}" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i> In</a>
@if($canLock)<button type="button" class="btn-primary" onclick="openModal('lock-payroll')"><i class="bi bi-lock" aria-hidden="true"></i> Chốt bảng lương</button>@endif
@if($canApprove)<button type="button" class="btn-primary" onclick="openModal('approve-payroll')"><i class="bi bi-check2-circle" aria-hidden="true"></i> Duyệt</button>@endif
@if(in_array($period->status, ['approved', 'paid'], true))@can('view-payouts')<a class="btn-secondary" href="{{ route('payouts.index') }}"><i class="bi bi-bank" aria-hidden="true"></i> Bảng chi lương</a>@endcan @endif
@if($canReopen)<button type="button" class="btn-secondary" onclick="openModal('reopen-payroll')"><i class="bi bi-unlock" aria-hidden="true"></i> Mở lại</button>@endif
@if($canDelete)<button type="button" class="btn-ghost text-red-600" onclick="openModal('delete-payroll-period')"><i class="bi bi-trash" aria-hidden="true"></i> Xoá</button>@endif
@endsection

@section('content')
@php
    $money = fn ($v) => number_format((float) $v, 0, ',', '.');
    $badge = ['open' => 'badge-warning', 'locked' => 'badge-info', 'approved' => 'badge-success', 'paid' => 'badge-success'];
    $groupText = ['allowance' => '', 'kpi' => 'text-blue-600 dark:text-blue-400', 'bonus' => 'text-blue-600 dark:text-blue-400', 'deduction' => 'text-blue-600 dark:text-blue-400'];
    $tabs = ['lines' => 'Bảng lương', 'reconcile' => 'Đối chiếu', 'payslips' => 'Phiếu lương', 'events' => 'Nhật ký'];
@endphp

@include('payroll.partials.unverified-banner')

@foreach(['calculate', 'status', 'acknowledge_unverified', 'file', 'value', 'amount', 'note', 'reason', 'field', 'code'] as $key)
    @if($errors->has($key) && ! old('_modal'))
    <div class="mb-3 rounded-lg bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200" role="alert">@foreach($errors->get($key) as $m)<p>{{ $m }}</p>@endforeach</div>
    @endif
@endforeach

<div class="mb-5 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
    <span class="badge {{ $badge[$period->status] ?? 'badge-neutral' }}">{{ $period->statusLabel() }}</span>
    @if($period->locked_at)<span>Chốt bởi {{ $period->locker?->name ?? '—' }} lúc {{ $period->locked_at->format('d/m/Y H:i') }}</span>@endif
    @if($period->approved_at)<span>· Duyệt bởi {{ $period->approver?->name ?? '—' }} lúc {{ $period->approved_at->format('d/m/Y H:i') }}</span>@endif
    @if($period->calculated_at)<span class="text-slate-500">· Tính lúc {{ $period->calculated_at->format('d/m/Y H:i') }}</span>@elseif($period->isOpen())<span class="text-amber-700 dark:text-amber-300">· Chưa tính lương</span>@endif
    @if($period->uses_unverified_parameters && ! $period->isOpen())<span class="badge badge-warning">Dùng tham số chưa xác nhận</span>@endif
</div>

<div class="mb-5 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6" aria-label="Tổng quan bảng lương">
    @foreach([
        ['Số người', number_format($totals['headcount'] ?? 0), 'bi-people', 'bg-pcrm-800', 'Nhân viên'],
        ['Tổng thu nhập', $money($totals['gross'] ?? 0), 'bi-wallet2', 'bg-slate-800', 'Đồng'],
        ['BH người lao động', $money($totals['insurance_employee'] ?? 0), 'bi-shield-check', 'bg-slate-700', 'Đồng'],
        ['Thuế TNCN', $money($totals['pit'] ?? 0), 'bi-receipt', 'bg-amber-800', 'Đồng'],
        ['Thực lĩnh', $money($totals['net'] ?? 0), 'bi-cash-stack', ($totals['net'] ?? 0) < 0 ? 'bg-rose-800' : 'bg-emerald-800', 'Đồng'],
        ['Chi phí công ty', $money($totals['total_cost'] ?? 0), 'bi-building', 'bg-pcrm-700', 'Đồng'],
    ] as [$label, $value, $icon, $color, $unit])
    <div class="min-w-0 rounded-2xl {{ $color }} p-4 text-white"><div class="flex items-start justify-between gap-2"><p class="text-xs font-semibold leading-relaxed text-white/90">{{ $label }}</p><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-white/15"><i class="bi {{ $icon }}" aria-hidden="true"></i></span></div><p class="mt-3 break-words text-lg font-bold tabular-nums">{{ $value }}</p><p class="mt-1 text-xs text-white/70">{{ $unit }}</p></div>
    @endforeach
</div>

@include('payroll.partials.guide')

<nav class="mb-4 flex flex-wrap gap-2 rounded-xl border border-slate-200 bg-white p-2 dark:border-slate-700 dark:bg-slate-800" aria-label="Các tab">
    @foreach($tabs as $key => $label)
    <a href="{{ route('payroll.show', ['period' => $period, 'tab' => $key]) }}" class="rounded-lg px-4 py-2 text-sm font-semibold {{ $tab === $key ? 'bg-pcrm-800 text-white' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700' }}" @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>

@if($importPreview)
@include('payroll.partials.import-preview')
@endif

@if($tab === 'lines')
    @if($lines->isEmpty())
    <div class="card p-8 text-center text-slate-500">Chưa có dòng lương nào{{ $period->isOpen() ? '. Bấm "Tính lương" để tạo từ cơ cấu nhân sự.' : '.' }}</div>
    @else
    @include('payroll.partials.payroll-grid')
    @endif
@elseif($tab === 'reconcile')
    @include('payroll.partials.reconcile-tab')
@elseif($tab === 'payslips')
    @include('payroll.partials.payslips-tab')
@else
    @include('payroll.partials.events-tab')
@endif

@include('payroll.partials.line-detail-modal')
@if($canCalculate)
@include('payroll.partials.item-edit-modal')
@include('payroll.partials.override-modal')
@include('payroll.partials.import-modal')
@endif
@if($canLock)@include('payroll.partials.lock-modal')@endif
@if($canApprove)@include('payroll.partials.approve-modal')@endif
@if($canReopen)@include('payroll.partials.reopen-modal')@endif
@if($canDelete)@include('payroll.partials.delete-modal')@endif
@include('hr.partials.modal-script')
@endsection
