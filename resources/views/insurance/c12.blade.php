@extends('layouts.admin')

@section('title', 'Mẫu C12')
@section('page-title', 'Mẫu C12')
@section('page-subtitle', 'Số liệu cơ quan BHXH gửi hằng tháng (nhập tay kèm file), tự đối soát với danh sách đóng của hệ thống')
@section('breadcrumb', 'Nhân sự / Bảo hiểm xã hội / Mẫu C12')

@section('page-actions')
<a class="btn-secondary" href="{{ route('insurance.index', array_filter(['branch' => $branchId, 'month' => $month])) }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Danh sách đóng</a>
@if($canUpload)
<button type="button" class="btn-primary" onclick="openModal('create-c12')"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nhập C12</button>
@endif
@endsection

@section('content')
@php($money = fn ($v) => number_format((float) $v, 0, ',', '.'))
@php($badge = ['matched' => 'badge-success', 'mismatched' => 'badge-danger', 'unchecked' => 'badge-neutral'])

<form method="GET" action="{{ route('insurance.c12.index') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
    <div class="min-w-48"><label for="c12-branch" class="form-label">Chi nhánh</label>
        <select class="form-input" id="c12-branch" name="branch"><option value="">Tất cả trong phạm vi</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branchId === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <div><label for="c12-month" class="form-label">Tháng</label><input type="month" class="form-input" id="c12-month" name="month" value="{{ $month }}"></div>
    <button class="btn-secondary" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i> Lọc</button>
</form>

<div class="card overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[900px] text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900">
                <tr><x-th-sort column="month" label="Tháng" /><x-th-sort column="branch" label="Chi nhánh" /><x-th-sort column="headcount" label="Số LĐ" class="text-right" /><x-th-sort column="insured_salary_fund" label="Quỹ lương đóng" class="text-right" /><x-th-sort column="amount_due" label="Số phải đóng" class="text-right" /><x-th-sort column="match_status" label="Đối soát" /><x-th-sort column="debt" label="Công nợ" /><th class="px-4 py-2"><span class="sr-only">Thao tác</span></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse($records as $r)
                @php($editable = $canEditRecord($r))
                <tr>
                    <td class="px-4 py-2 font-medium tabular-nums">{{ $r->period_start->format('m/Y') }}</td>
                    <td class="px-4 py-2">{{ $r->branch?->name }}@if($r->unit_code)<p class="text-xs text-slate-500">Mã đơn vị {{ $r->unit_code }}</p>@endif</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $r->headcount }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $money($r->insured_salary_fund) }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $money($r->amount_due) }}</td>
                    <td class="px-4 py-2">
                        <span class="badge {{ $badge[$r->match_status] ?? 'badge-neutral' }}">{{ $r->statusLabel() }}</span>
                        @if($r->match_status === 'mismatched')
                        <ul class="mt-1 space-y-0.5 text-xs text-red-700 dark:text-red-300">
                            @foreach($r->mismatches ?? [] as $m)
                            <li>{{ $m['label'] }}: C12 {{ $money($m['c12']) }}, hệ thống {{ $money($m['system']) }}</li>
                            @endforeach
                        </ul>
                        @elseif($r->match_status === 'unchecked')
                        <p class="mt-1 max-w-xs text-xs text-slate-500">Chưa đối soát: bảng lương tháng này chưa chốt hoặc chưa đặt ngưỡng chênh lệch (tham số insurance.c12_tolerance).</p>
                        @endif
                    </td>
                    <td class="px-4 py-2 text-xs">
                        @if($r->hasDebt())
                        <span class="badge badge-danger">Có nợ</span>
                        <p class="mt-1">Số dư kỳ trước: {{ $money($r->prior_balance) }}@if((float) $r->late_interest > 0) · Chậm đóng: {{ $money($r->late_interest) }}@endif</p>
                        @else<span class="text-slate-400">Không</span>@endif
                    </td>
                    <td class="whitespace-nowrap px-4 py-2 text-right">
                        @if($r->file_path)<a class="btn-ghost" href="{{ route('insurance.c12.download', $r) }}" aria-label="Tải file C12 tháng {{ $r->period_start->format('m/Y') }}" title="{{ $r->file_name }}"><i class="bi bi-download" aria-hidden="true"></i></a>@endif
                        @if($editable)
                        <button type="button" class="btn-ghost" aria-label="Sửa" data-c12="{{ json_encode(['id' => $r->id, 'label' => ($r->branch?->name ?? '').' · '.$r->period_start->format('m/Y'), 'unit_code' => $r->unit_code, 'headcount' => $r->headcount,
                            'insured_salary_fund' => (int) round((float) $r->insured_salary_fund), 'amount_due' => (int) round((float) $r->amount_due), 'amount_paid' => $r->amount_paid === null ? '' : (int) round((float) $r->amount_paid),
                            'prior_balance' => (int) round((float) $r->prior_balance), 'late_interest' => (int) round((float) $r->late_interest), 'note' => $r->note, 'file_name' => $r->file_name], JSON_UNESCAPED_UNICODE) }}"
                            data-action="{{ route('insurance.c12.update', $r) }}" onclick="openEditC12(this)"><i class="bi bi-pencil" aria-hidden="true"></i></button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">Chưa có số liệu C12{{ ($branchId || $month) ? ' khớp bộ lọc' : '' }}.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($records->hasPages())<div class="border-t border-slate-200 p-3 dark:border-slate-700">{{ $records->links() }}</div>@endif
</div>

@if($canUpload)
@include('insurance.partials.c12-create-modal')
@include('insurance.partials.c12-edit-modal')
@endif
@include('hr.partials.modal-script')
@endsection
