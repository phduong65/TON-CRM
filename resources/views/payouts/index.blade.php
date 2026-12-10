@extends('layouts.admin')

@section('title', 'Bảng chi lương')
@section('page-title', 'Bảng chi lương')
@section('page-subtitle', 'Lập lô chi lương theo kỳ đã duyệt: chuyển khoản hoặc tiền mặt')
@section('breadcrumb', 'Nhân sự / Bảng chi lương')

@section('page-actions')
@if($canCreate)
<button type="button" class="btn-primary" onclick="openModal('create-payout')"><i class="bi bi-plus-lg" aria-hidden="true"></i> Lập bảng chi</button>
@endif
@endsection

@section('content')
@php($badge = ['draft' => 'badge-warning', 'exported' => 'badge-info', 'paid' => 'badge-success', 'void' => 'badge-danger'])
@php($money = fn ($v) => number_format((float) $v, 0, ',', '.'))

@if($approved->isNotEmpty())
<div class="card mb-4 overflow-hidden">
    <div class="border-b border-slate-200 px-4 py-2 text-sm font-semibold dark:border-slate-700">Kỳ lương đã duyệt, đang chờ chi</div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[640px] text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900"><tr><th class="px-4 py-2">Tháng</th><th class="px-4 py-2">Chi nhánh</th><th class="px-4 py-2 text-right">Cần chi</th><th class="px-4 py-2 text-right">Đã vào bảng chi</th><th class="px-4 py-2 text-right">Đã chi</th></tr></thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @foreach($approved as $p)
                @php($pg = $progress[$p->id])
                <tr>
                    <td class="px-4 py-2 font-medium tabular-nums">{{ $p->periodLabel() }}</td>
                    <td class="px-4 py-2">{{ $p->branch?->name }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $pg['payable'] }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $pg['assigned'] }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $pg['paid'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<form method="GET" action="{{ route('payouts.index') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
    <div class="min-w-48"><label for="po-branch" class="form-label">Chi nhánh</label>
        <select class="form-input" id="po-branch" name="branch"><option value="">Tất cả</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branchId === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <div><label for="po-type" class="form-label">Hình thức</label>
        <select class="form-input" id="po-type" name="type"><option value="">Tất cả</option>@foreach(\App\Models\PayrollPayoutBatch::TYPES as $k => $label)<option value="{{ $k }}" @selected($type === $k)>{{ $label }}</option>@endforeach</select></div>
    <div><label for="po-status" class="form-label">Trạng thái</label>
        <select class="form-input" id="po-status" name="status"><option value="">Tất cả</option>@foreach(\App\Models\PayrollPayoutBatch::STATUSES as $k => $label)<option value="{{ $k }}" @selected($status === $k)>{{ $label }}</option>@endforeach</select></div>
    <button class="btn-secondary" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i> Lọc</button>
</form>

<div class="card overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[820px] text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900">
                <tr><x-th-sort column="code" label="Mã bảng chi" /><x-th-sort column="month" label="Tháng" /><x-th-sort column="branch" label="Chi nhánh" /><x-th-sort column="type" label="Hình thức" /><x-th-sort column="status" label="Trạng thái" /><x-th-sort column="person_count" label="Số người" class="text-right" /><x-th-sort column="total_amount" label="Tổng tiền" class="text-right" /><th class="px-4 py-2"><span class="sr-only">Thao tác</span></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse($batches as $b)
                <tr>
                    <td class="px-4 py-2 font-medium tabular-nums">{{ $b->code }}</td>
                    <td class="px-4 py-2 tabular-nums">{{ $b->period?->periodLabel() }}</td>
                    <td class="px-4 py-2">{{ $b->branch?->name }}</td>
                    <td class="px-4 py-2">{{ $b->typeLabel() }}</td>
                    <td class="px-4 py-2"><span class="badge {{ $badge[$b->status] ?? 'badge-neutral' }}">{{ $b->statusLabel() }}</span></td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $b->person_count }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $money($b->total_amount) }}</td>
                    <td class="whitespace-nowrap px-4 py-2 text-right"><a class="btn-secondary" href="{{ route('payouts.show', $b) }}"><i class="bi bi-eye" aria-hidden="true"></i> Mở</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">Chưa có bảng chi lương nào{{ ($branchId || $type || $status) ? ' khớp bộ lọc' : '' }}.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($batches->hasPages())<div class="border-t border-slate-200 p-3 dark:border-slate-700">{{ $batches->links() }}</div>@endif
</div>

@if($canCreate)
@include('payouts.partials.create-modal')
@endif
@include('hr.partials.modal-script')
@if($canCreate && $selected)
<script>document.addEventListener('DOMContentLoaded', function () { openModal('create-payout'); });</script>
@endif
@endsection
