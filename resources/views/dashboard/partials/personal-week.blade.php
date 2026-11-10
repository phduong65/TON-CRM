@php
    $weekStart = $now->copy()->startOfWeek();
    $weekDays = collect(range(0, 6))->map(fn ($offset) => $weekStart->copy()->addDays($offset));
    $weekdayLabels = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
    $upcomingWeekSchedules = $myWeekSchedules->flatten(1)
        ->filter(fn ($schedule) => $schedule->work_date->toDateString() >= $now->toDateString())
        ->sortBy(fn ($schedule) => $schedule->work_date->format('Y-m-d') . ($schedule->effectiveShift()?->start_time ?? '00:00'))
        ->take(3);
@endphp
<section class="dashboard-personal-week card mb-6" aria-labelledby="personalWeekTitle">
    <div class="flex flex-wrap items-center justify-between gap-2 px-5 pt-4">
        <div class="flex items-center gap-2.5">
            <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-300"><i class="bi bi-calendar-week" aria-hidden="true"></i></span>
            <h2 id="personalWeekTitle" class="text-base font-bold text-slate-900 dark:text-white">Lịch làm việc tuần này</h2>
        </div>
        @can('view-own-schedule')
            <a href="{{ route('my-schedule.index') }}" class="text-xs font-semibold text-slate-500 hover:text-red-700 focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700 dark:text-slate-300 dark:hover:text-red-300">Xem lịch chi tiết <i class="bi bi-arrow-right ml-0.5" aria-hidden="true"></i></a>
        @endcan
    </div>
    <div class="grid grid-cols-7 gap-1.5 px-5 pt-3 sm:gap-2" aria-label="Số ca được xếp trong từng ngày của tuần">
        @foreach ($weekDays as $index => $day)
            @php
                $daySchedules = $myWeekSchedules->get($day->toDateString(), collect());
                $isToday = $day->isSameDay($now);
            @endphp
            <div class="rounded-lg border px-1 py-1.5 text-center {{ $isToday ? 'border-emerald-300 bg-emerald-50 text-emerald-950 dark:border-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-100' : ($day->isWeekend() ? 'border-red-100 bg-red-50/70 text-red-900 dark:border-red-900/40 dark:bg-red-900/20 dark:text-red-200' : 'border-slate-200 bg-white text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200') }}">
                <span class="block text-[11px] font-bold">{{ $weekdayLabels[$index] }}</span>
                <span class="block text-[11px] tabular-nums">{{ $day->format('d/m') }}</span>
                <span class="mt-0.5 block text-[10px] opacity-70">{{ $daySchedules->count() ? $daySchedules->count() . ' ca' : '—' }}</span>
            </div>
        @endforeach
    </div>
    <div class="px-5 pb-4 pt-3">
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
            <div class="flex items-center gap-3 border-t border-slate-100 py-2 text-xs dark:border-slate-700/70">
                <span class="w-1.5 self-stretch rounded-full {{ $state === 'Hoàn thành' ? 'bg-slate-300' : ($state === 'Đang làm' ? 'bg-emerald-500' : 'bg-red-700') }}" aria-hidden="true"></span>
                <span class="w-20 shrink-0 font-semibold tabular-nums text-slate-500 dark:text-slate-400">{{ $schedule->work_date->format('d/m') }} · {{ substr($shift?->start_time ?? $schedule->custom_start_time ?? '', 0, 5) }}</span>
                <span class="min-w-0 flex-1 truncate font-semibold text-slate-800 dark:text-slate-100">{{ $shift?->name ?? 'Ca linh hoạt' }}</span>
                <span class="shrink-0 rounded-full px-2 py-0.5 font-semibold {{ $state === 'Hoàn thành' ? 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300' : ($state === 'Đang làm' ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-300') }}">{{ $state }}</span>
            </div>
        @empty
            <p class="border-t border-slate-100 py-3 text-center text-xs text-slate-500 dark:border-slate-700/70 dark:text-slate-400">Không có ca làm sắp tới trong tuần này.</p>
        @endforelse
    </div>
</section>
