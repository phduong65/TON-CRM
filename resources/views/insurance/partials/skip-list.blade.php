@php($money = fn ($v) => number_format((float) $v, 0, ',', '.'))
<p class="mb-3 text-xs text-slate-500">Nhân viên có dòng lương tháng {{ $monthLabel }} nhưng không đóng bảo hiểm, kèm lý do ghi nhận khi tính lương.</p>
<div class="card overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[560px] text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900"><tr><th class="px-4 py-2">Nhân viên</th><th class="px-4 py-2">Chi nhánh</th><th class="px-4 py-2">Lý do không đóng</th><th class="px-4 py-2 text-right">Kinh phí công đoàn</th></tr></thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse($skipped as $l)
                <tr>
                    <td class="px-4 py-2 font-medium">{{ $l->employee?->name }} <span class="text-xs font-normal text-slate-500">{{ $l->employee?->code }}</span></td>
                    <td class="px-4 py-2 text-xs">{{ $branchNames[$l->branch_id] ?? '' }}</td>
                    <td class="px-4 py-2">{{ $l->skipReasonLabel() }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $money($l->er_union_fund) }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="px-4 py-8 text-center text-slate-500">Mọi nhân viên có dòng lương trong tháng này đều đóng bảo hiểm.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
