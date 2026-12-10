@extends('layouts.admin')

@section('title', 'Cơ cấu nhân sự')
@section('page-title', 'Cơ cấu nhân sự')
@section('page-subtitle', 'Bảng lương dự kiến theo tháng: ai được trả lương, theo hợp đồng nào, chi phí dự kiến')
@section('breadcrumb', 'Nhân sự / Cơ cấu nhân sự')

@section('page-actions')
@if($canEdit && $creatableBranches->isNotEmpty())
<button type="button" class="btn-primary" onclick="openModal('create-staffing-sheet')"><i class="bi bi-plus-lg" aria-hidden="true"></i> Tạo cơ cấu tháng</button>
@endif
@endsection

@section('content')
@php($badge = ['draft' => 'badge-warning', 'approved' => 'badge-success'])

@include('payroll.partials.unverified-banner')

<section class="mb-5 grid gap-3 sm:grid-cols-3" aria-label="Tổng quan cơ cấu nhân sự">
    <div class="rounded-2xl bg-pcrm-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Cơ cấu trong danh sách</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-table" aria-hidden="true"></i></span></div><p class="mt-2 text-3xl font-bold tabular-nums">{{ number_format($sheets->total()) }}</p><p class="mt-1 text-xs text-white/85">Theo bộ lọc hiện tại</p></div>
    <div class="rounded-2xl bg-amber-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Bản nháp quá hạn</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-alarm" aria-hidden="true"></i></span></div><p class="mt-2 text-3xl font-bold tabular-nums">{{ number_format($overdue) }}</p><p class="mt-1 text-xs text-white/85">Theo chi nhánh đang chọn · mọi tháng</p></div>
    <div class="rounded-2xl bg-slate-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Chưa lập tháng này</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-calendar-x" aria-hidden="true"></i></span></div><p class="mt-2 text-3xl font-bold tabular-nums">{{ number_format($missingCurrent) }}</p><p class="mt-1 text-xs text-white/85">Chi nhánh trong phạm vi đang xem</p></div>
</section>

@include('payroll-staffing.partials.guide')

<form method="GET" action="{{ route('payroll-staffing.index') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
    <div class="min-w-48"><label for="ps-branch" class="form-label">Chi nhánh</label>
        <select class="form-input" id="ps-branch" name="branch"><option value="">Tất cả</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branchId === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <div><label for="ps-month" class="form-label">Tháng</label><input type="month" class="form-input" id="ps-month" name="month" value="{{ $month }}"></div>
    <div><label for="ps-status" class="form-label">Trạng thái</label>
        <select class="form-input" id="ps-status" name="status"><option value="">Tất cả</option>@foreach(\App\Models\PayrollStaffingSheet::STATUSES as $k => $label)<option value="{{ $k }}" @selected($status === $k)>{{ $label }}</option>@endforeach</select></div>
    <button class="btn-primary" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i> Lọc</button>
    @if($branchId || $month || $status)<a href="{{ route('payroll-staffing.index') }}" class="btn-secondary">Xóa lọc</a>@endif
</form>

<div class="card overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-slate-700"><div><h2 class="text-base font-bold text-slate-900 dark:text-white">Danh sách cơ cấu</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Theo dõi cơ cấu theo chi nhánh, kỳ lương và trạng thái.</p></div><span class="rounded-lg bg-pcrm-50 px-3 py-1.5 text-xs font-semibold tabular-nums text-pcrm-700 dark:bg-slate-700 dark:text-pcrm-200">{{ number_format($sheets->total()) }} cơ cấu</span></div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[820px] text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900">
                <tr><x-th-sort column="month" label="Tháng" /><x-th-sort column="branch" label="Chi nhánh" /><x-th-sort column="status" label="Trạng thái" /><x-th-sort column="lines_count" label="Số nhân viên" class="text-right" /><x-th-sort column="due_on" label="Hạn chốt" /><x-th-sort column="source" label="Nguồn" /><th class="px-4 py-2"><span class="sr-only">Thao tác</span></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse($sheets as $s)
                @php($late = $s->isDraft() && $s->due_on && $s->due_on->lt(today()))
                <tr class="table-tr-hover">
                    <td class="px-4 py-2 font-semibold tabular-nums">{{ $s->periodLabel() }}</td>
                    <td class="px-4 py-2">{{ $s->branch?->name }}</td>
                    <td class="px-4 py-2"><span class="badge {{ $badge[$s->status] ?? 'badge-neutral' }}">{{ $s->statusLabel() }}</span>@if($s->reopened_count > 0)<span class="ml-1 text-xs text-slate-500">mở lại {{ $s->reopened_count }} lần</span>@endif</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $s->lines_count }}</td>
                    <td class="px-4 py-2 text-xs">@if($s->due_on)<span class="{{ $late ? 'font-semibold text-red-600 dark:text-red-400' : '' }}">{{ $s->due_on->format('d/m/Y') }}@if($late) · quá hạn @endif</span>@else — @endif</td>
                    <td class="px-4 py-2 text-xs">{{ \App\Models\PayrollStaffingSheet::SOURCES[$s->source] ?? $s->source }}</td>
                    <td class="whitespace-nowrap px-4 py-2 text-right"><a class="btn-secondary" href="{{ route('payroll-staffing.show', $s) }}"><i class="bi bi-table" aria-hidden="true"></i> Mở</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">Chưa có cơ cấu nhân sự nào{{ ($branchId || $month || $status) ? ' khớp bộ lọc' : '' }}.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($sheets->hasPages())<div class="border-t border-slate-200 p-3 dark:border-slate-700">{{ $sheets->links() }}</div>@endif
</div>

@if($canEdit && $creatableBranches->isNotEmpty())
@include('payroll-staffing.partials.create-modal')
@endif
@include('hr.partials.modal-script')
@endsection
