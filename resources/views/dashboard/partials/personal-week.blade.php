@php
    $weekStart = $now->copy()->startOfWeek();
    $weekDays = collect(range(0, 6))->map(fn ($offset) => $weekStart->copy()->addDays($offset));
    $weekdayLabels = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
    $upcomingWeekSchedules = $myWeekSchedules->flatten(1)
        ->filter(fn ($schedule) => $schedule->work_date->toDateString() >= $now->toDateString())
        ->sortBy(fn ($schedule) => $schedule->work_date->format('Y-m-d') . ($schedule->effectiveShift()?->start_time ?? '00:00'))
        ->take(3);
@endphp
<section class="dashboard-personal-week card mb-6 overflow-hidden" aria-labelledby="personalWeekTitle">
    <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-5 sm:px-6">
        <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-red-50 text-base text-red-700 dark:bg-red-900/30 dark:text-red-300"><i class="bi bi-calendar-week" aria-hidden="true"></i></span>
            <div>
                <h2 id="personalWeekTitle" class="text-base font-bold text-slate-900 dark:text-white">Lịch làm việc tuần này</h2>
                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $weekStart->format('d/m') }} – {{ $weekStart->copy()->addDays(6)->format('d/m/Y') }}</p>
            </div>
        </div>
        @can('view-own-schedule')
            <a href="{{ route('my-schedule.index') }}" class="text-xs font-semibold text-slate-500 hover:text-red-700 focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700 dark:text-slate-300 dark:hover:text-red-300">Xem lịch chi tiết <i class="bi bi-arrow-right ml-0.5" aria-hidden="true"></i></a>
        @endcan
    </div>
    <div class="grid grid-cols-7 gap-1.5 px-5 pt-5 sm:gap-2 sm:px-6" aria-label="Số ca được xếp trong từng ngày của tuần">
        @foreach ($weekDays as $index => $day)
            @php
                $daySchedules = $myWeekSchedules->get($day->toDateString(), collect());
                $isToday = $day->isSameDay($now);
            @endphp
            <div class="min-w-0 rounded-xl border px-1 py-2.5 text-center sm:py-3 {{ $isToday ? 'border-emerald-300 bg-emerald-50 text-emerald-950 ring-1 ring-emerald-200 dark:border-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-100 dark:ring-emerald-800' : ($day->isWeekend() ? 'border-slate-100 bg-slate-50/70 text-slate-500 dark:border-slate-700 dark:bg-slate-800/50 dark:text-slate-400' : 'border-slate-100 bg-slate-50/50 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200') }}" @if($isToday) aria-current="date" @endif>
                <span class="block text-[10px] font-bold uppercase tracking-wide sm:text-xs">{{ $weekdayLabels[$index] }}</span>
                <span class="mt-1 block text-sm font-bold tabular-nums sm:text-base">{{ $day->format('d') }}</span>
                <span class="mt-1 block text-[10px] font-medium opacity-70">{{ $daySchedules->count() ? $daySchedules->count() . ' ca' : '—' }}</span>
            </div>
        @endforeach
    </div>
    <div class="px-5 pb-5 pt-5 sm:px-6">
        <div class="mb-2 flex items-center justify-between gap-2">
            <h3 class="text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">Ca làm sắp tới</h3>
            <span class="text-xs text-slate-400 dark:text-slate-500">{{ $upcomingWeekSchedules->count() }} ca</span>
        </div>
        @forelse ($upcomingWeekSchedules as $schedule)
            @php
                $shift = $schedule->effectiveShift();
                $log = $schedule->attendanceLog;
                $state = match (true) {
                    (bool) $log?->check_out_at => 'Hoàn thành',
                    (bool) $log?->check_in_at => 'Đang làm',
                    $schedule->endAt()?->lessThan($now) ?? false => 'Chưa chấm công',
                    $schedule->startAt()?->lessThanOrEqualTo($now) ?? false => 'Chưa check-in',
                    default => 'Sắp tới',
                };
            @endphp
            <div class="flex items-center gap-3 border-t border-slate-100 py-3 text-xs dark:border-slate-700/70">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400" aria-hidden="true"><i class="bi bi-clock"></i></span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $shift?->name ?? 'Ca linh hoạt' }}</p>
                    <p class="mt-0.5 tabular-nums text-slate-500 dark:text-slate-400">{{ $schedule->work_date->format('d/m') }} · {{ substr($shift?->start_time ?? $schedule->custom_start_time ?? '', 0, 5) }}</p>
                </div>
                <span class="shrink-0 rounded-full px-2.5 py-1 font-semibold {{ $state === 'Hoàn thành' ? 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300' : ($state === 'Đang làm' ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : ($state === 'Sắp tới' ? 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300' : 'bg-amber-50 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300')) }}">{{ $state }}</span>
            </div>
        @empty
            <p class="border-t border-slate-100 py-3 text-center text-xs text-slate-500 dark:border-slate-700/70 dark:text-slate-400">Không có ca làm sắp tới trong tuần này.</p>
        @endforelse
    </div>
</section>
