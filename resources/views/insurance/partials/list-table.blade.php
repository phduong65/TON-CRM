@php($money = fn ($v) => number_format((float) $v, 0, ',', '.'))
<div class="card overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[960px] text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900">
                <tr><x-th-sort column="employee" label="Nhân viên" /><x-th-sort column="branch" label="Chi nhánh" /><x-th-sort column="insured_salary" label="Lương đóng" class="text-right" /><x-th-sort column="base_social" label="Căn cứ BHXH, BHYT" class="text-right" /><x-th-sort column="employee_total" label="Người lao động" class="text-right" /><x-th-sort column="employer_total" label="Doanh nghiệp" class="text-right" /><x-th-sort column="total" label="Tổng nộp" class="text-right" /><x-th-sort column="change_type" label="Biến động" /></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse($lines as $l)
                <tr>
                    <td class="px-4 py-2 font-medium">{{ $l->employee?->name }} <span class="text-xs font-normal text-slate-500">{{ $l->employee?->code }}</span>
                        @unless($l->is_insured)<p class="text-xs text-slate-500">Không đóng: {{ $l->skipReasonLabel() }}</p>@endunless</td>
                    <td class="px-4 py-2 text-xs">{{ $branchNames[$l->branch_id] ?? '' }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $money($l->insured_salary) }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $money($l->base_social) }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $money($l->employee_total) }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $money($l->employer_total) }}</td>
                    <td class="px-4 py-2 text-right font-semibold tabular-nums">{{ $money($l->total) }}</td>
                    <td class="px-4 py-2">@if($l->change_type !== 'none')<span class="badge badge-info">{{ \App\Models\InsuranceMonthlyLine::CHANGE_TYPES[$l->change_type] ?? $l->change_type }}</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">Chưa có danh sách đóng BHXH tháng {{ $monthLabel }}. Danh sách được dựng khi bảng lương của tháng được chốt.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($lines->hasPages())<div class="border-t border-slate-200 p-3 dark:border-slate-700">{{ $lines->links() }}</div>@endif
</div>
