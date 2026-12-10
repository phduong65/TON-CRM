@php
    $stats = $calendar['stats'];
    $dow = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
    $q = fn (string $m) => array_filter(array_merge($dashboardQuery ?? ['branch_id' => $branchId, 'range' => $range], ['month' => $m, 'demo_payroll' => ($payrollDemo ?? false) ? 1 : null]));
    $otText = rtrim(rtrim(number_format((float) $stats['ot'], 2, '.', ''), '0'), '.');
    $onTimeCount = $stats['on_time'] ?? null;
    $onTimePct = $stats['on_time_percent'] ?? null;
    $onTimeText = ($stats['logs'] ?? null) === 0 ? '—' : ($onTimeCount !== null
        ? $onTimeCount.' lượt'.($onTimePct !== null ? ' · '.$onTimePct.'%' : '')
        : ($onTimePct === null ? '—' : $onTimePct.'%'));
    $eventDays = collect($calendar['days'])->filter(fn ($d) => $d['late'] || $d['ot'] > 0 || $d['leave'] || $d['holiday'] || $d['birthdays'])->values();
@endphp
<section class="card flex h-full min-h-0 flex-col @container" id="hrd-calendar" aria-labelledby="hrd-calendar-title">
    <div class="shrink-0 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-4 dark:border-slate-800 sm:px-5">
        <div>
            <h2 id="hrd-calendar-title" class="font-heading text-base font-semibold text-slate-900 dark:text-white"><i class="bi bi-calendar3 me-2 text-pcrm-700 dark:text-pcrm-300" aria-hidden="true"></i>Lịch đi làm</h2>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Tổng hợp chấm công và ngày nghỉ theo tháng</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @can('view-attendance')<a href="{{ route('attendance-logs.index') }}" class="btn-secondary btn-sm">Báo cáo <i class="bi bi-arrow-right" aria-hidden="true"></i></a>@endcan
            <div class="flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 p-1 dark:border-slate-700 dark:bg-slate-800">
                <a href="{{ route('hr-dashboard.index', $q($prevMonth)).'#hrd-calendar' }}" class="btn-ghost btn-sm" aria-label="Tháng trước"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
                <span class="min-w-24 text-center text-sm font-semibold tabular-nums text-slate-800 dark:text-slate-100">{{ $month->format('m/Y') }}</span>
                <a href="{{ route('hr-dashboard.index', $q($nextMonth)).'#hrd-calendar' }}" class="btn-ghost btn-sm" aria-label="Tháng sau"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
            </div>
        </div>
    </div>
    <div class="flex-1 p-4 sm:p-5">
        <div class="grid gap-4 @lg:grid-cols-[minmax(0,1fr)_10rem]">
            {{-- Thống kê tóm tắt: trên lịch khi hẹp, cột phải khi rộng --}}
            <div class="flex flex-col gap-3 @lg:order-2">
                <div class="grid grid-cols-2 gap-2 @lg:grid-cols-1">
                    <div class="rounded-xl bg-emerald-800 p-3 dark:ring-1 dark:ring-white/10">
                        <p class="text-sm text-white/85">Đúng giờ</p>
                        <p class="mt-1 font-heading text-2xl font-bold tabular-nums text-white" id="hrd-ontime">{{ $onTimeText }}</p>
                    </div>
                    <div class="rounded-xl bg-red-800 p-3 dark:ring-1 dark:ring-white/10">
                        <p class="text-sm text-white/85">Lượt muộn</p>
                        <p class="mt-1 font-heading text-2xl font-bold tabular-nums text-white" id="hrd-late">{{ $stats['late'] }}</p>
                    </div>
                    <div class="rounded-xl bg-amber-800 p-3 dark:ring-1 dark:ring-white/10">
                        <p class="text-sm text-white/85">Giờ tăng ca</p>
                        <p class="mt-1 font-heading text-2xl font-bold tabular-nums text-white" id="hrd-ot">{{ $otText === '' ? '0' : $otText }}</p>
                    </div>
                    <div class="rounded-xl bg-blue-800 p-3 dark:ring-1 dark:ring-white/10">
                        <p class="text-sm text-white/85">Ngày nghỉ</p>
                        <p class="mt-1 font-heading text-2xl font-bold tabular-nums text-white" id="hrd-leave">{{ $stats['leave'] }}</p>
                    </div>
                </div>
            </div>

            {{-- Lịch: danh sách (mobile) / lưới (md+) --}}
            <div class="min-w-0 @lg:order-1">
                <div class="md:hidden">
                    @if($eventDays->isEmpty())
                        <p class="text-sm text-slate-600 dark:text-slate-300">Không có sự kiện chấm công trong tháng</p>
                    @else
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800" aria-label="Ngày có sự kiện chấm công">
                        @foreach($eventDays as $d)
                        @php $wd = $dow[\Carbon\Carbon::parse($d['date'])->dayOfWeekIso - 1]; @endphp
                        <li class="flex items-start gap-3 py-2" data-date="{{ $d['date'] }}" data-late="{{ $d['late'] }}" data-ot="{{ $d['ot'] }}" data-leave="{{ $d['leave'] }}" @if($d['holiday']) data-holiday="1" @endif>
                            <div class="w-12 shrink-0 text-center"><p class="text-lg font-bold leading-none tabular-nums text-slate-800 dark:text-slate-100">{{ $d['day'] }}</p><p class="text-xs text-slate-600 dark:text-slate-300">{{ $wd }}</p></div>
                            <div class="flex flex-wrap gap-1.5 text-xs">
                                @if($d['holiday'])<span class="rounded-full bg-rose-50 px-2 py-0.5 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300">Lễ: {{ $d['holiday'] }}</span>@endif
                                @if($d['late'])<span class="rounded-full bg-red-50 px-2 py-0.5 tabular-nums text-red-700 dark:bg-red-950/40 dark:text-red-300">Muộn {{ $d['late'] }}</span>@endif
                                @if($d['ot'] > 0)<span class="rounded-full bg-amber-50 px-2 py-0.5 tabular-nums text-amber-700 dark:bg-amber-950/40 dark:text-amber-300">OT {{ $d['ot'] }}h</span>@endif
                                @if($d['leave'])<span class="rounded-full bg-blue-50 px-2 py-0.5 tabular-nums text-blue-700 dark:bg-blue-950/40 dark:text-blue-300">Nghỉ {{ $d['leave'] }}</span>@endif
                                @if($d['birthdays'])<span class="rounded-full bg-rank-50 px-2 py-0.5 text-rank-700 dark:bg-slate-800 dark:text-rank-300"><i class="bi bi-gift" aria-hidden="true"></i> Sinh nhật: {{ implode(', ', $d['birthdays']) }}</span>@endif
                            </div>
                        </li>
                        @endforeach
                    </ul>
                    @endif
                </div>
                <div class="hidden md:grid md:grid-cols-7 gap-1.5">
                    @foreach($dow as $d)<div class="rounded-md bg-slate-100 py-2 text-center text-xs font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200">{{ $d }}</div>@endforeach
                    @for($i = 0; $i < $calendar['offset']; $i++)<div></div>@endfor
                    @foreach($calendar['days'] as $d)
                        @php
                            $tip = ($d['holiday'] ? 'Lễ: '.$d['holiday'].'. ' : '')
                                .'Muộn: '.$d['late'].'. OT: '.$d['ot'].'h. Nghỉ phép: '.$d['leave'].'.'
                                .($d['birthdays'] ? ' Sinh nhật: '.implode(', ', $d['birthdays']).'.' : '');
                            $bg = $d['holiday'] ? 'bg-rose-50 dark:bg-rose-950/40 border-rose-300 dark:border-rose-800' : ($d['weekend'] ? 'bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700' : 'bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-700');
                        @endphp
                        <div class="flex min-h-[54px] flex-col rounded-lg border p-1.5 text-xs {{ $bg }}" role="group" title="{{ $tip }}" aria-label="Ngày {{ $d['day'] }}. {{ $tip }}" data-date="{{ $d['date'] }}" data-late="{{ $d['late'] }}" data-ot="{{ $d['ot'] }}" data-leave="{{ $d['leave'] }}" @if($d['holiday']) data-holiday="1" @endif>
                            <div class="flex items-center justify-between gap-1">
                                <span class="font-semibold tabular-nums {{ $d['holiday'] ? 'text-rose-700 dark:text-rose-300' : 'text-slate-800 dark:text-slate-100' }}">{{ $d['day'] }}</span>
                                @if($d['birthdays'])<i class="bi bi-gift text-rank-700 dark:text-rank-300" role="img" aria-label="Sinh nhật"></i>@endif
                            </div>
                            @if($d['holiday'])<p class="truncate text-xs leading-tight text-rose-700 dark:text-rose-300">{{ $d['holiday'] }}</p>@endif
                            <div class="mt-auto flex items-center gap-1 @2xl:hidden" aria-hidden="true">
                                @if($d['late'])<span class="h-2 w-2 rounded-full bg-red-700 dark:bg-red-400"></span>@endif
                                @if($d['ot'] > 0)<span class="h-2 w-2 rounded-full bg-amber-700 dark:bg-amber-400"></span>@endif
                                @if($d['leave'])<span class="h-2 w-2 rounded-full bg-blue-700 dark:bg-blue-400"></span>@endif
                            </div>
                            <div class="mt-auto hidden min-w-0 flex-col gap-0.5 @2xl:flex" aria-hidden="true">
                                @if($d['late'])<span class="truncate text-xs font-medium leading-tight tabular-nums text-red-700 dark:text-red-300">Muộn {{ $d['late'] }}</span>@endif
                                @if($d['ot'] > 0)<span class="truncate text-xs font-medium leading-tight tabular-nums text-amber-700 dark:text-amber-300">OT {{ $d['ot'] }}</span>@endif
                                @if($d['leave'])<span class="truncate text-xs font-medium leading-tight tabular-nums text-blue-700 dark:text-blue-300">Nghỉ {{ $d['leave'] }}</span>@endif
                            </div>
                        </div>
                    @endforeach
                </div>
                <ul class="mt-3 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-slate-600 dark:text-slate-300" aria-label="Chú giải màu lịch">
                    <li class="inline-flex items-center gap-1.5"><span class="inline-block h-3 w-3 rounded border border-rose-300 bg-rose-50 dark:border-rose-800 dark:bg-rose-950/40" aria-hidden="true"></span>Lễ</li>
                    <li class="inline-flex items-center gap-1.5"><span class="inline-block h-3 w-3 rounded border border-slate-400 bg-slate-100 dark:border-slate-500 dark:bg-slate-700" aria-hidden="true"></span>Cuối tuần</li>
                    <li class="inline-flex items-center gap-1.5"><i class="bi bi-gift text-rank-700 dark:text-rank-300" aria-hidden="true"></i>Có sinh nhật</li>
                    <li class="hidden items-center gap-1.5 md:inline-flex"><span class="inline-block h-2 w-2 rounded-full bg-red-700 dark:bg-red-400" aria-hidden="true"></span>Muộn</li>
                    <li class="hidden items-center gap-1.5 md:inline-flex"><span class="inline-block h-2 w-2 rounded-full bg-amber-700 dark:bg-amber-400" aria-hidden="true"></span>Tăng ca</li>
                    <li class="hidden items-center gap-1.5 md:inline-flex"><span class="inline-block h-2 w-2 rounded-full bg-blue-700 dark:bg-blue-400" aria-hidden="true"></span>Nghỉ</li>
                </ul>
            </div>
        </div>
    </div>
</section>
