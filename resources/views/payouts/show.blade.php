@extends('layouts.admin')

@section('title', 'Bảng chi '.$batch->code)
@section('page-title', 'Bảng chi '.$batch->code)
@section('page-subtitle', $batch->typeLabel().' · tháng '.$period->periodLabel().' · '.$batch->branch?->name)
@section('breadcrumb', 'Nhân sự / Bảng chi lương / '.$batch->code)

@section('page-actions')
<a class="btn-secondary" href="{{ route('payouts.index') }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Danh sách</a>
@if($canExport)<form method="POST" action="{{ route('payouts.export', $batch) }}" class="inline">@csrf<button class="btn-secondary" type="submit"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i> Xuất file ngân hàng</button></form>@endif
@if($batch->type === 'bank' && $sensitive && ! $reveal)<form method="POST" action="{{ route('payouts.reveal', $batch) }}" class="inline">@csrf<button class="btn-secondary" type="submit"><i class="bi bi-eye" aria-hidden="true"></i> Hiện số tài khoản</button></form>@endif
@if($batch->type === 'cash' && ! $batch->isVoid())<a class="btn-secondary" href="{{ route('payouts.print', $batch) }}" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i> In phiếu ký nhận</a>@endif
@if($canManage && in_array($batch->status, ['draft', 'exported'], true))
<button type="button" class="btn-primary" onclick="openModal('mark-paid-payout')"><i class="bi bi-check2-circle" aria-hidden="true"></i> Đánh dấu đã chi</button>
<button type="button" class="btn-secondary" onclick="openModal('void-payout')"><i class="bi bi-x-circle" aria-hidden="true"></i> Huỷ bảng chi</button>
@endif
@endsection

@section('content')
@php($badge = ['draft' => 'badge-warning', 'exported' => 'badge-info', 'paid' => 'badge-success', 'void' => 'badge-danger'])
@php($money = fn ($v) => number_format((float) $v, 0, ',', '.'))

<div class="card mb-4 grid gap-4 p-4 text-sm sm:grid-cols-4">
    <div><div class="text-xs text-slate-500">Trạng thái</div><span class="badge {{ $badge[$batch->status] ?? 'badge-neutral' }}">{{ $batch->statusLabel() }}</span></div>
    <div><div class="text-xs text-slate-500">Số người</div><div class="tabular-nums">{{ $batch->person_count }}</div></div>
    <div><div class="text-xs text-slate-500">Tổng tiền</div><div class="tabular-nums">{{ $money($batch->total_amount) }}</div></div>
    <div><div class="text-xs text-slate-500">Bảng lương</div><a class="text-blue-600 underline" href="{{ route('payroll.show', $period) }}">Tháng {{ $period->periodLabel() }}</a></div>
    @if($batch->exported_at)<div><div class="text-xs text-slate-500">Xuất file lúc</div><div>{{ $batch->exported_at->format('d/m/Y H:i') }}</div></div>@endif
    @if($batch->paid_at)<div><div class="text-xs text-slate-500">Chi lúc</div><div>{{ $batch->paid_at->format('d/m/Y H:i') }}</div></div>@endif
    @if($batch->isVoid())<div class="sm:col-span-2"><div class="text-xs text-slate-500">Lý do huỷ</div><div>{{ $batch->void_reason }}</div></div>@endif
</div>
@if($batch->type === 'bank' && ! $reveal)
<p class="mb-4 rounded-lg bg-slate-50 p-3 text-sm text-slate-600 dark:bg-slate-900 dark:text-slate-300">Số tài khoản được che. @if($sensitive)Bấm "Hiện số tài khoản" để xem đầy đủ; lượt xem được ghi nhật ký.@else Bạn không có quyền xem dữ liệu nhạy cảm của nhân viên.@endif</p>
@endif

<div class="card overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900">
                <tr><th class="px-4 py-2">Nhân viên</th>@if($batch->type === 'bank')<th class="px-4 py-2">Số tài khoản</th>@if($reveal)<th class="px-4 py-2">Ngân hàng</th><th class="px-4 py-2">Chủ tài khoản</th>@endif @else<th class="px-4 py-2">Đã nhận</th>@endif<th class="px-4 py-2 text-right">Số tiền</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @foreach($lines as $l)
                <tr>
                    <td class="px-4 py-2">{{ $l->employee?->name }} <span class="text-xs text-slate-500">{{ $l->employee?->code }}</span></td>
                    @if($batch->type === 'bank')
                        <td class="px-4 py-2 tabular-nums">{{ $reveal ? $l->bank_account : $l->maskedAccount() }}</td>
                        @if($reveal)<td class="px-4 py-2">{{ $l->bank_name }}@if($l->bank_branch) <span class="text-xs text-slate-500">· {{ $l->bank_branch }}</span>@endif</td><td class="px-4 py-2">{{ $l->account_holder }}</td>@endif
                    @else
                        <td class="px-4 py-2 text-xs">
                            @if($l->received_at)<span class="badge badge-success">{{ $l->received_at->format('d/m H:i') }}</span>@else<span class="text-slate-500">Chưa nhận</span>@endif
                            @if($canManage && in_array($batch->status, ['draft', 'exported'], true))
                            <form method="POST" action="{{ route('payout-lines.received', $l) }}" class="ml-2 inline">@csrf @method('PUT')<input type="hidden" name="received" value="{{ $l->received_at ? 0 : 1 }}"><button class="btn-secondary" type="submit">{{ $l->received_at ? 'Bỏ ghi nhận' : 'Đã nhận' }}</button></form>
                            @endif
                        </td>
                    @endif
                    <td class="px-4 py-2 text-right tabular-nums">{{ $money($l->amount) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>

@if($canManage && in_array($batch->status, ['draft', 'exported'], true))
@include('payouts.partials.mark-paid-modal')
@include('payouts.partials.void-modal')
@endif
@include('hr.partials.modal-script')
@endsection
