@extends('layouts.admin')

@section('title', 'Bảo hiểm xã hội')
@section('page-title', 'Bảo hiểm xã hội')
@section('page-subtitle', 'Danh sách đóng BHXH theo tháng, biến động cần báo cơ quan, tổng theo quỹ. Số liệu lấy từ bảng lương đã chốt.')
@section('breadcrumb', 'Nhân sự / Bảo hiểm xã hội')

@section('page-actions')
<a class="btn-secondary" href="{{ route('insurance.c12.index', array_filter(['branch' => $branchId, 'month' => $month])) }}"><i class="bi bi-file-earmark-text" aria-hidden="true"></i> Mẫu C12</a>
<a class="btn-secondary" href="{{ route('insurance.settings.index', array_filter(['branch' => $branchId])) }}"><i class="bi bi-gear" aria-hidden="true"></i> Thiết lập</a>
@if($canExport)
<a class="btn-secondary" href="{{ route('insurance.export', array_filter(['branch' => $branchId, 'month' => $month])) }}"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i> Xuất Excel</a>
@endif
@endsection

@section('content')
@php($money = fn ($v) => number_format((float) $v, 0, ',', '.'))

@include('payroll.partials.unverified-banner')

<form method="GET" action="{{ route('insurance.index') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
    <input type="hidden" name="tab" value="{{ $tab }}">
    <div class="min-w-48"><label for="ins-branch" class="form-label">Chi nhánh</label>
        <select class="form-input" id="ins-branch" name="branch"><option value="">Tất cả trong phạm vi</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branchId === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <div><label for="ins-month" class="form-label">Tháng</label><input type="month" class="form-input" id="ins-month" name="month" value="{{ $month }}"></div>
    <button class="btn-secondary" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i> Xem</button>
</form>

<div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <div class="card p-4"><p class="text-xs text-slate-500">Số lao động đóng tháng {{ $monthLabel }}</p><p class="mt-1 text-2xl font-bold tabular-nums">{{ $totals['headcount'] }}</p></div>
    <div class="card p-4"><p class="text-xs text-slate-500">Quỹ lương đóng bảo hiểm</p><p class="mt-1 text-2xl font-bold tabular-nums">{{ $money($totals['insured_salary_fund']) }}</p></div>
    <div class="card p-4"><p class="text-xs text-slate-500">Tổng nộp BHXH (người lao động + doanh nghiệp)</p><p class="mt-1 text-2xl font-bold tabular-nums">{{ $money($totals['total']) }}</p></div>
    <div class="card p-4"><p class="text-xs text-slate-500">Kinh phí công đoàn (nộp riêng)</p><p class="mt-1 text-2xl font-bold tabular-nums">{{ $money($totals['union']) }}</p></div>
</div>

<div class="mb-4 flex flex-wrap gap-1.5" role="tablist" aria-label="Nhóm hiển thị">
    @foreach($tabs as $key => $label)
    <a href="{{ route('insurance.index', array_filter(['tab' => $key, 'branch' => $branchId, 'month' => $month])) }}" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
       class="inline-flex h-9 items-center gap-1.5 rounded-lg border px-3 text-sm font-medium {{ $tab === $key ? 'border-pcrm-600 bg-pcrm-600 text-white' : 'border-slate-200 bg-white text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300' }}">
        {{ $label }}
        @if($key === 'changes' && $unreportedCount > 0)<span class="badge badge-warning">{{ $unreportedCount }}</span>@endif
        @if($key === 'skipped' && $skippedCount > 0)<span class="badge badge-neutral">{{ $skippedCount }}</span>@endif
    </a>
    @endforeach
</div>

@if($tab === 'list')
    @include('insurance.partials.list-table')
@elseif($tab === 'changes')
    @include('insurance.partials.changes-table')
@elseif($tab === 'funds')
    @include('insurance.partials.fund-table')
@else
    @include('insurance.partials.skip-list')
@endif

@if($tab === 'changes' && $changes->contains(fn ($c) => ! $c->isReported() && $canManage($c->branch_id ? (int) $c->branch_id : null)))
@include('insurance.partials.report-change-modal')
@endif
@include('hr.partials.modal-script')
@endsection
