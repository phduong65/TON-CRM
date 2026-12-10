@extends('layouts.admin')

@section('title', $asset->code.' · Tài sản')
@section('page-title', $asset->name)
@section('page-subtitle', $asset->code.' · '.($asset->category?->name))
@section('breadcrumb', 'Nhân sự / Thiết bị, tài sản / '.$asset->code)

@section('page-actions')
<a class="btn-secondary" href="{{ route('assets.index') }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Về danh sách</a>
@endsection

@section('content')
@php
    $money = fn ($v) => number_format((float) $v, 0, ',', '.');
    $statusBadge = ['stock' => 'badge-info', 'in_use' => 'badge-success', 'repair' => 'badge-warning', 'lost' => 'badge-danger', 'disposed' => 'badge-neutral'];
    $info = [
        'Trạng thái' => '<span class="badge '.($statusBadge[$asset->status] ?? 'badge-neutral').'">'.e($asset->statusLabel()).'</span>',
        'Loại' => e($asset->isDigital() ? 'Phần mềm / tài khoản' : 'Thiết bị vật lý'),
        'Chi nhánh' => e($asset->branch?->name),
        'Ngày mua' => e($asset->purchase_date?->format('d/m/Y') ?? '—'),
        'Nguyên giá' => e($money($asset->original_value)).' đ',
        'Thời gian sử dụng' => e($asset->useful_life_months ? $asset->useful_life_months.' tháng' : 'Không khấu hao'),
        ($asset->status === 'disposed' ? 'Giá trị tại ngày thanh lý' : 'Giá trị còn lại') => e($money($residual)).' đ',
        'Tình trạng' => e($asset->condition ?: '—'),
        'Số serial' => e($asset->serial_no ?: '—'),
        'Nhà cung cấp' => e($asset->vendor ?: '—'),
    ];
    if ($asset->status === 'disposed') { $info['Ngày thanh lý'] = e($asset->disposed_on?->format('d/m/Y') ?? '—'); }
    if ($asset->isDigital()) {
        $info += ['Gói dịch vụ' => e($asset->plan_name ?: '—'), 'Lượt cấp' => e($asset->openAssignments->count().'/'.$asset->seats), 'Gia hạn kế tiếp' => e($asset->renewal_date?->format('d/m/Y') ?? '—'),
            'Chu kỳ gia hạn' => e($asset->renewal_cycle_months ? $asset->renewal_cycle_months.' tháng' : '—'), 'Chi phí mỗi kỳ' => e($asset->renewal_cost !== null ? $money($asset->renewal_cost).' đ' : '—'), 'Tài khoản' => e($asset->account_ref ?: '—')];
    }
@endphp
<div class="grid gap-4 lg:grid-cols-3">
    <section class="card p-5 lg:col-span-2" aria-label="Thông tin tài sản">
        <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
            @foreach($info as $label => $html)<div><dt class="text-xs text-slate-500">{{ $label }}</dt><dd class="mt-0.5 font-medium">{!! $html !!}</dd></div>@endforeach
        </dl>
        @if($asset->note)<p class="mt-4 border-t border-slate-200 pt-3 text-sm dark:border-slate-700">{{ $asset->note }}</p>@endif
    </section>
    <section class="card p-5" aria-label="Người đang giữ">
        <h2 class="text-sm font-semibold">Người đang giữ</h2>
        <ul class="mt-3 space-y-2 text-sm">
            @forelse($asset->openAssignments as $a)<li>{{ $a->employee?->name }} <span class="font-mono text-xs text-slate-500">{{ $a->employee?->code }}</span>@if($a->employee && ! $a->employee->is_active) <span class="badge badge-danger">Đã nghỉ</span>@endif<p class="text-xs text-slate-500">từ {{ $a->assigned_on->format('d/m/Y') }}</p></li>@empty<li class="text-slate-500">Không có ai đang giữ.</li>@endforelse
        </ul>
    </section>
</div>

<section class="card mt-4 overflow-hidden" aria-label="Lịch sử bàn giao">
    <h2 class="border-b border-slate-200 px-5 py-3 text-sm font-semibold dark:border-slate-700">Lịch sử bàn giao</h2>
    <div class="overflow-auto">
        <table class="w-full min-w-[720px] text-sm"><thead><tr>@foreach(['Nhân viên', 'Ngày giao', 'Phiếu giao', 'Tình trạng lúc giao', 'Ngày thu hồi', 'Phiếu thu hồi', 'Tình trạng lúc thu hồi'] as $label)<th class="table-th">{{ $label }}</th>@endforeach</tr></thead><tbody>
        @forelse($history as $h)
        <tr class="border-b border-slate-200 last:border-0 dark:border-slate-700">
            <td class="px-4 py-2">{{ $h->employee?->name }} <span class="font-mono text-xs text-slate-500">{{ $h->employee?->code }}</span></td>
            <td class="px-4 py-2">{{ $h->assigned_on->format('d/m/Y') }}</td>
            <td class="px-4 py-2">@if($h->handoverDocument)<a class="hover:underline" target="_blank" rel="noopener" href="{{ route('asset-documents.print', $h->handover_document_id) }}">{{ $h->handoverDocument->doc_no }}</a>@endif</td>
            <td class="px-4 py-2">{{ $h->condition_out ?: '—' }}</td>
            <td class="px-4 py-2">{{ $h->returned_on?->format('d/m/Y') ?? 'Đang giữ' }}</td>
            <td class="px-4 py-2">@if($h->returnDocument)<a class="hover:underline" target="_blank" rel="noopener" href="{{ route('asset-documents.print', $h->return_document_id) }}">{{ $h->returnDocument->doc_no }}</a>@else — @endif</td>
            <td class="px-4 py-2">{{ $h->condition_in ?: '—' }}</td>
        </tr>
        @empty<tr><td colspan="7" class="p-8 text-center text-slate-500">Chưa từng bàn giao.</td></tr>@endforelse
        </tbody></table>
    </div>
</section>
@endsection
