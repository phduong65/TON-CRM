{{-- Thẻ tiến độ một người mới. Cần $o (Onboarding đã nạp employee, owners) và $next (các việc chưa xong, đã sắp thứ tự). --}}
@php
    $statusBadge = ['active' => 'badge-info', 'completed' => 'badge-success', 'cancelled' => 'badge-neutral'];
    $first = $next->first();
    $late = $next->filter(fn ($t) => $t->due_date && $t->due_date->lt(today()))->count();
@endphp
<article class="card flex flex-col gap-3 p-4">
    <div class="flex items-start justify-between gap-2">
        <div class="min-w-0"><a class="font-semibold hover:underline" href="{{ route('onboarding.show', $o) }}">{{ $o->employee?->name }}</a><p class="font-mono text-xs text-slate-500">{{ $o->employee?->code }} · {{ $o->employee?->team?->name }}</p></div>
        <span class="badge shrink-0 {{ $statusBadge[$o->status] ?? 'badge-neutral' }}">{{ $o->statusLabel() }}</span>
    </div>
    <div>
        <div class="h-2 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $o->progressPercent() }}"><div class="h-full rounded-full bg-pcrm-600" style="width: {{ $o->progressPercent() }}%"></div></div>
        <p class="mt-1 text-xs text-slate-500">{{ $o->done_tasks }}/{{ $o->total_tasks }} việc · {{ $o->progressPercent() }}% · từ {{ $o->start_date->format('d/m/Y') }}</p>
    </div>
    <dl class="grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
        <div><dt class="text-slate-500">Nhân sự</dt><dd>{{ $o->hrOwner?->name ?? '—' }}</dd></div>
        <div><dt class="text-slate-500">Trưởng bộ phận</dt><dd>{{ $o->manager?->name ?? '—' }}</dd></div>
        <div><dt class="text-slate-500">Thiết bị, tài khoản</dt><dd>{{ $o->itOwner?->name ?? '—' }}</dd></div>
        <div><dt class="text-slate-500">Đồng hành</dt><dd>{{ $o->buddy?->name ?? '—' }}</dd></div>
    </dl>
    @if($o->status === 'active' && $first)
    <p class="rounded-lg bg-slate-50 p-2 text-xs dark:bg-slate-700/40"><span class="text-slate-500">Việc tiếp theo:</span> {{ $first->title }} · <span class="{{ $first->due_date && $first->due_date->lt(today()) ? 'font-semibold text-red-600 dark:text-red-400' : '' }}">hạn {{ $first->due_date?->format('d/m/Y') ?? '—' }}</span>@if($late) · <span class="badge badge-danger">{{ $late }} quá hạn</span>@endif</p>
    @endif
    <a class="btn-secondary mt-auto justify-center" href="{{ route('onboarding.show', $o) }}"><i class="bi bi-list-check" aria-hidden="true"></i> Xem checklist</a>
</article>
