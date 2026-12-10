<div class="card overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[640px] text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900"><tr><th class="px-4 py-2">Thời gian</th><th class="px-4 py-2">Hành động</th><th class="px-4 py-2">Người thực hiện</th><th class="px-4 py-2">Lý do</th></tr></thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse($events as $e)
                <tr><td class="px-4 py-2 tabular-nums">{{ $e->created_at?->format('d/m/Y H:i') }}</td><td class="px-4 py-2">{{ $e->actionLabel() }}@if($e->from_status && $e->to_status && $e->from_status !== $e->to_status) <span class="text-xs text-slate-500">({{ \App\Models\PayrollPeriod::STATUSES[$e->from_status] ?? $e->from_status }} → {{ \App\Models\PayrollPeriod::STATUSES[$e->to_status] ?? $e->to_status }})</span>@endif</td>
                    <td class="px-4 py-2">{{ $e->actor?->name ?? '—' }}</td><td class="px-4 py-2">{{ $e->reason ?? '' }}</td></tr>
            @empty
                <tr><td colspan="4" class="px-4 py-8 text-center text-slate-500">Chưa có sự kiện nào.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
