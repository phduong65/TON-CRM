{{-- Banner "Cần thu hồi": nhân viên đã nghỉ việc nhưng còn giữ tài sản. $recall = nhóm theo employee_id --}}
<section class="mb-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-100" aria-label="Cần thu hồi">
    <p class="flex items-center gap-2 font-semibold"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i> Cần thu hồi: {{ $recall->count() }} nhân viên đã nghỉ việc nhưng còn giữ tài sản</p>
    <ul class="mt-2 space-y-1">
        @foreach($recall->take(5) as $employeeId => $rows)
        <li class="flex flex-wrap items-center justify-between gap-2">
            <span>{{ $rows->first()->employee?->name }} <span class="font-mono text-xs">{{ $rows->first()->employee?->code }}</span> · {{ $rows->map(fn ($r) => $r->asset?->code)->filter()->implode(', ') }}</span>
            <a class="underline" href="{{ route('assets.index', ['tab' => 'holders', 'employee_id' => $employeeId]) }}">Mở để thu hồi</a>
        </li>
        @endforeach
    </ul>
    @if($recall->count() > 5)<p class="mt-2 text-xs">và {{ $recall->count() - 5 }} nhân viên khác.</p>@endif
</section>
