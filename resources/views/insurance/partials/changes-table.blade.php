@php($money = fn ($v) => $v === null ? '—' : number_format((float) $v, 0, ',', '.'))
<p class="mb-3 text-xs text-slate-500">Biến động được so với danh sách đóng của tháng trước cùng chi nhánh. Khi đã báo cơ quan BHXH, hãy đánh dấu để hệ thống ghi lại số tham chiếu và người báo. Hiện cả biến động chưa báo của các tháng trước.</p>
<div class="card overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[820px] text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900">
                <tr><th class="px-4 py-2">Nhân viên</th><th class="px-4 py-2">Chi nhánh</th><th class="px-4 py-2">Tháng</th><th class="px-4 py-2">Loại</th><th class="px-4 py-2 text-right">Lương đóng cũ</th><th class="px-4 py-2 text-right">Lương đóng mới</th><th class="px-4 py-2">Trạng thái</th><th class="px-4 py-2"><span class="sr-only">Thao tác</span></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse($changes as $c)
                <tr>
                    <td class="px-4 py-2 font-medium">{{ $c->employee?->name }} <span class="text-xs font-normal text-slate-500">{{ $c->employee?->code }}</span></td>
                    <td class="px-4 py-2 text-xs">{{ $c->branch?->name }}</td>
                    <td class="px-4 py-2 tabular-nums">{{ $c->period_start->format('m/Y') }}</td>
                    <td class="px-4 py-2"><span class="badge badge-info">{{ $c->typeLabel() }}</span></td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $money($c->from_salary) }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $money($c->to_salary) }}</td>
                    <td class="px-4 py-2">
                        @if($c->isReported())
                        <span class="badge badge-success">{{ $c->previously_reported_at ? 'Đã báo lại' : 'Đã báo' }}</span>
                        <p class="text-xs text-slate-500">{{ $c->reported_at->format('d/m/Y') }}@if($c->reporter) · {{ $c->reporter->name }}@endif @if($c->reference_no) · Số {{ $c->reference_no }}@endif</p>
                        @elseif($c->resubmit_required)
                        <span class="badge badge-danger">Cần báo bổ sung</span>
                        <p class="max-w-xs text-xs text-slate-500">{{ \App\Models\InsuranceChangeReport::RESUBMIT_REASONS[$c->resubmit_reason] ?? '' }}</p>
                        @else
                        <span class="badge badge-warning">Chưa báo</span>
                        @endif
                        @if($c->previously_reported_at)
                        <p class="text-xs text-slate-500">Đã khai: {{ $c->previous_from_salary === null ? '—' : number_format((float) $c->previous_from_salary, 0, ',', '.') }} → {{ $c->previous_to_salary === null ? '—' : number_format((float) $c->previous_to_salary, 0, ',', '.') }}</p>
                        <p class="text-xs text-slate-500">Đã từng báo ngày {{ $c->previously_reported_at->format('d/m/Y') }}@if($c->previous_reference_no) · Số {{ $c->previous_reference_no }}@endif</p>
                        @endif
                        @if($c->note)<p class="max-w-xs text-xs text-slate-500" title="{{ $c->note }}">{{ \Illuminate\Support\Str::limit($c->note, 80) }}</p>@endif
                    </td>
                    <td class="whitespace-nowrap px-4 py-2 text-right">
                        @if(! $c->isReported() && $canManage($c->branch_id ? (int) $c->branch_id : null))
                        <button type="button" class="btn-secondary" data-id="{{ $c->id }}" data-action="{{ route('insurance.changes.report', $c) }}" data-label="{{ $c->employee?->name }} · {{ $c->typeLabel() }} · {{ $c->period_start->format('m/Y') }}" onclick="openReportInsuranceChange(this)"><i class="bi bi-check2-circle" aria-hidden="true"></i> Đã báo</button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">Không có biến động nào cần báo. Biến động chỉ phát sinh khi đã có danh sách đóng của tháng trước để so sánh.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
