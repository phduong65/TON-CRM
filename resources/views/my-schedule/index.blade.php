@extends('layouts.admin')

@section('title', 'Lịch làm việc')
@section('page-title', 'Lịch làm việc')
@section('page-subtitle', 'Lịch ca làm việc của bạn theo tuần')
@section('breadcrumb', 'Ca làm việc & Chấm công')

@push('styles')
{{-- Giữ khối <style>: ghi đè DOM do thư viện FullCalendar sinh ra (không có class Tailwind để gắn trực tiếp). --}}
<style>
    #workCalendar { --fc-border-color: var(--color-slate-200); --fc-page-bg-color: transparent; }
    .dark #workCalendar { --fc-border-color: var(--color-slate-800); }

    #workCalendar .fc-toolbar { margin-bottom: 1.25rem !important; }
    #workCalendar .fc-toolbar-title { font-size: 1rem; font-weight: 700; color: var(--color-slate-900); letter-spacing: -0.02em; text-transform: uppercase; }
    .dark #workCalendar .fc-toolbar-title { color: var(--color-white); }

    #workCalendar .fc-button {
        background: var(--color-white); border: 1px solid var(--color-slate-200); color: var(--color-slate-700);
        box-shadow: none !important; text-transform: none; font-weight: 600; padding: 0.3rem 0.9rem; font-size: 0.75rem;
        border-radius: 0.5rem !important; transition: background-color .2s ease, border-color .2s ease, color .2s ease;
    }
    .dark #workCalendar .fc-button { background: var(--color-slate-800); border-color: var(--color-slate-700); color: var(--color-slate-300); }
    #workCalendar .fc-button:hover { background: var(--color-slate-50); border-color: var(--color-slate-300); color: var(--color-slate-900); }
    .dark #workCalendar .fc-button:hover { background: var(--color-slate-700); border-color: var(--color-slate-600); color: var(--color-white); }
    #workCalendar .fc-button:focus-visible { outline: 2px solid var(--color-pcrm-600); outline-offset: 2px; }
    #workCalendar .fc-button-active { background: var(--color-pcrm-600) !important; border-color: var(--color-pcrm-600) !important; color: var(--color-white) !important; }
    #workCalendar .fc-today-button:disabled { opacity: 0.5; }
    #workCalendar .fc-button-group { gap: 0.375rem; }
    #workCalendar .fc-button-group .fc-button { border-radius: 0.5rem !important; margin: 0 !important; }

    #workCalendar .fc-scrollgrid { border-radius: 1rem; overflow: hidden; border-color: var(--fc-border-color) !important; border: 1px solid var(--fc-border-color) !important; }
    #workCalendar .fc-col-header-cell { background: rgba(248, 250, 252, 0.8); padding: 0; }
    .dark #workCalendar .fc-col-header-cell { background: rgba(255, 255, 255, 0.02); }
    #workCalendar .fc-col-header-cell.fc-day-sat,
    #workCalendar .fc-col-header-cell.fc-day-sun { background: color-mix(in srgb, var(--color-pcrm-600) 4%, transparent); }
    .dark #workCalendar .fc-col-header-cell.fc-day-sat,
    .dark #workCalendar .fc-col-header-cell.fc-day-sun { background: color-mix(in srgb, var(--color-pcrm-600) 8%, transparent); }

    #workCalendar .fc-col-header-cell-cushion,
    #workCalendar .fc-daygrid-day-number { color: var(--color-slate-600); font-size: 0.75rem; text-decoration: none; font-weight: 600; }
    .dark #workCalendar .fc-col-header-cell-cushion,
    .dark #workCalendar .fc-daygrid-day-number { color: var(--color-slate-300); }

    #workCalendar .fc-daygrid-day-number { padding: 0rem 0.5rem; }
    #workCalendar .fc-day-sat .fc-daygrid-day-frame,
    #workCalendar .fc-day-sun .fc-daygrid-day-frame { background: rgba(241, 245, 249, 0.35); }
    .dark #workCalendar .fc-day-sat .fc-daygrid-day-frame,
    .dark #workCalendar .fc-day-sun .fc-daygrid-day-frame { background: rgba(255, 255, 255, 0.01); }
    #workCalendar .fc-day-today { background: color-mix(in srgb, var(--color-pcrm-600) 4%, transparent) !important; }
    .dark #workCalendar .fc-day-today { background: color-mix(in srgb, var(--color-pcrm-600) 9%, transparent) !important; }
    #workCalendar .fc-day-today .fc-daygrid-day-number {
        background: var(--color-pcrm-600); color: var(--color-white); border-radius: 9999px;
        width: 1.5rem; height: 1.5rem; display: inline-flex; align-items: center; justify-content: center;
        padding: 0; margin: 0.25rem 0.375rem 0 0; font-size: 0.75rem;
    }
    #workCalendar .fc-daygrid-day-frame { min-height: 120px; padding: 2px; }
    #workCalendar .fc-daygrid-day-events { margin-top: 3px; }
    #workCalendar .fc-daygrid-event-harness + .fc-daygrid-event-harness { margin-top: 4px; }

    /* Chế độ danh sách của FullCalendar (desktop) */
    #workCalendar .fc-list {
        background: var(--color-white) !important;
        border: 1px solid var(--color-slate-200) !important;
        border-radius: 1rem !important;
        overflow: hidden;
    }
    .dark #workCalendar .fc-list {
        background: var(--color-slate-900) !important;
        border-color: var(--color-slate-800) !important;
    }
    #workCalendar .fc-list-day-cushion {
        background: var(--color-slate-50) !important;
        padding: 12px 18px !important;
    }
    .dark #workCalendar .fc-list-day-cushion {
        background: rgba(255, 255, 255, 0.02) !important;
    }
    #workCalendar .fc-list-day-text {
        font-size: 0.875rem !important;
        font-weight: 700 !important;
        color: var(--color-slate-800) !important;
        text-decoration: none !important;
    }
    .dark #workCalendar .fc-list-day-text {
        color: var(--color-white) !important;
    }
    #workCalendar .fc-list-day-side-text {
        font-size: 0.875rem !important;
        font-weight: 600 !important;
        color: var(--color-slate-500) !important;
    }
    #workCalendar .fc-list-event td {
        padding: 10px 16px !important;
    }
    #workCalendar .fc-list-event-title {
        font-weight: 600 !important;
        font-size: 0.875rem !important;
    }
    #workCalendar .fc-list-event-time { display: none; }

    /* Thẻ sự kiện trên lưới tháng */
    #workCalendar .fc-daygrid-event {
        background: var(--color-white) !important;
        border: 1px solid var(--color-slate-200) !important;
        border-left: 4px solid var(--fc-event-border-color, var(--color-slate-400)) !important;
        color: var(--color-slate-800) !important;
        border-radius: 0.5rem !important;
        padding: 2px 8px !important;
        margin: 2px 4px !important;
        box-shadow: 0 1px 2px rgb(15 23 42 / 0.04) !important;
    }
    .dark #workCalendar .fc-daygrid-event {
        background: var(--color-slate-900) !important;
        border-color: var(--color-slate-800) !important;
        color: var(--color-slate-300) !important;
    }
    #workCalendar .fc-event-past { opacity: 0.65; }
    #workCalendar .fc-event-past:hover { opacity: 1; }

    .wc-event-chip { line-height: 1.25; }

    /* FullCalendar sinh DOM riêng, nên bố cục lịch cần các bộ chọn này. */
    #workCalendar { --fc-border-color: #e4e7ec; --fc-today-bg-color: transparent; }
    #workCalendar .fc-toolbar { gap: 1rem; margin-bottom: 1.5rem !important; }
    #workCalendar .fc-toolbar-chunk { display: flex; align-items: center; gap: .5rem; }
    #workCalendar .fc-toolbar-title { color: #202b3b; font-size: 1.25rem; font-weight: 600; letter-spacing: -.025em; text-transform: none; }
    #workCalendar .fc-button { min-height: 2.5rem; padding: .45rem .9rem; border-color: #dadfe6; border-radius: .5rem !important; font-size: .8125rem; font-weight: 600; }
    #workCalendar .fc-prev-button, #workCalendar .fc-next-button { width: 2.5rem; padding: 0; border-color: transparent; border-radius: 50% !important; }
    #workCalendar .fc-button-active { background: #f1f4f9 !important; border-color: #d7dfe9 !important; color: #253c5c !important; }
    #workCalendar .fc-scrollgrid { border-radius: .75rem; }
    #workCalendar .fc-col-header-cell, #workCalendar .fc-col-header-cell.fc-day-sat, #workCalendar .fc-col-header-cell.fc-day-sun { background: #fff; padding: .65rem 0 .55rem; }
    #workCalendar .fc-col-header-cell-cushion { color: #697586; font-size: .7rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; }
    #workCalendar .fc-daygrid-day-top { justify-content: center; }
    #workCalendar .fc-daygrid-day-number { display: flex; width: 1.875rem; height: 1.875rem; align-items: center; justify-content: center; margin: .3rem auto .1rem; padding: 0; border-radius: 50%; color: #465468; font-size: .75rem; font-weight: 500; }
    #workCalendar .fc-day-today { background: transparent !important; }
    #workCalendar .fc-day-today .fc-daygrid-day-number { width: 1.875rem; height: 1.875rem; margin: .3rem auto .1rem; background: #1a73e8; color: #fff; font-weight: 700; }
    #workCalendar .fc-day-sat .fc-daygrid-day-frame, #workCalendar .fc-day-sun .fc-daygrid-day-frame { background: transparent; }
    #workCalendar .fc-day-other .fc-daygrid-day-number { opacity: .55; }
    #workCalendar .fc-daygrid-day-frame { min-height: 120px; padding: 0 1px 4px; }
    #workCalendar .fc-daygrid-day-events { margin-top: 2px; }
    #workCalendar .fc-daygrid-event { display: block; margin: 2px 4px !important; padding: 4px 7px !important; border: 0 !important; border-radius: 5px !important; background: color-mix(in srgb, var(--wc-event-color, #1a73e8) 14%, white) !important; color: #25364d !important; box-shadow: none !important; cursor: pointer; }
    #workCalendar .fc-daygrid-event:hover { filter: brightness(.96); }
    #workCalendar .fc-daygrid-event:focus-visible { outline: 2px solid #1a73e8; outline-offset: 2px; }
    #workCalendar .fc-event-past { opacity: 1; }
    .wc-event-chip { display: flex; min-width: 0; align-items: center; gap: .375rem; line-height: 1.3; }
    .wc-event-dot { width: .5rem; height: .5rem; flex: none; border-radius: 50%; background: var(--wc-event-color, #1a73e8); }
    .wc-event-time { flex: none; font-size: .7rem; font-weight: 600; font-variant-numeric: tabular-nums; }
    .wc-event-title { min-width: 0; overflow: hidden; color: inherit; font-size: .7rem; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
    .dark #workCalendar { --fc-border-color: #384658; }
    .dark #workCalendar .fc-toolbar-title, .dark #workCalendar .fc-daygrid-day-number { color: #e2e8f0; }
    .dark #workCalendar .fc-col-header-cell, .dark #workCalendar .fc-col-header-cell.fc-day-sat, .dark #workCalendar .fc-col-header-cell.fc-day-sun { background: #172334; }
    .dark #workCalendar .fc-col-header-cell-cushion { color: #aebccc; }
    .dark #workCalendar .fc-daygrid-event { background: color-mix(in srgb, var(--wc-event-color, #1a73e8) 30%, #172334) !important; color: #f1f5f9 !important; }
    .dark #workCalendar .fc-day-today .fc-daygrid-day-number { color: #fff; }
    @media (max-width: 640px) {
        #workCalendar .fc-toolbar { flex-wrap: wrap; }
        #workCalendar .fc-toolbar-title { font-size: 1rem; }
        #workCalendar .fc-daygrid-day-frame { min-height: 90px; }
        #workCalendar .fc-daygrid-event { margin-inline: 2px !important; padding: 3px !important; }
        #workCalendar .wc-event-time { display: none; }
    }
</style>
@endpush

@section('content')
    @php
        // Trạng thái chấm công -> badge chuẩn của hệ thống.
        $attBadge = ['done' => 'badge-success', 'active' => 'badge-info', 'missed' => 'badge-danger', 'upcoming' => 'badge-neutral'];
    @endphp
    <div class="relative pb-12">
        <div class="space-y-3">
            @if ($isMobileDevice)
                {{-- MOBILE VIEW: danh sách thẻ theo ngày --}}
                @php
                    $today = now()->toDateString();
                @endphp

                <!-- Month Navigator Chevrons -->
                <div class="card flex items-center justify-between p-3">
                    <a aria-label="Tháng trước" href="{{ route('my-schedule.index', ['month' => $prevDate->month, 'year' => $prevDate->year]) }}" class="btn-secondary h-10 w-10 !p-0">
                        <i class="bi bi-chevron-left" aria-hidden="true"></i>
                    </a>
                    <div class="text-center">
                        <h3 class="text-sm font-semibold text-slate-800 dark:text-slate-100 uppercase tracking-wide">Tháng {{ $month }} / {{ $year }}</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Lịch làm việc & Ca chấm công</p>
                    </div>
                    <a aria-label="Tháng sau" href="{{ route('my-schedule.index', ['month' => $nextDate->month, 'year' => $nextDate->year]) }}" class="btn-secondary h-10 w-10 !p-0">
                        <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    </a>
                </div>

                <!-- Today's Shift Info (only shown if there is a shift/leave today) -->
                @php
                    $todayData = $daysInMonth[$today] ?? null;
                    $todaySchedules = $todayData['schedules'] ?? collect();
                    $todayLeaves = $todayData['leaves'] ?? collect();
                @endphp

                @if($todaySchedules->isNotEmpty() || $todayLeaves->isNotEmpty())
                    <a href="{{ route('attendance.index') }}" class="card block p-4 hover:border-pcrm-500/40 dark:hover:border-pcrm-500/30">
                        <div class="flex items-center justify-between mb-3">
                            <h3 class="text-sm font-semibold text-slate-800 dark:text-slate-100 flex items-center gap-1.5">
                                <i class="bi bi-calendar-event text-pcrm-600 dark:text-pcrm-400" aria-hidden="true"></i> Ca làm việc hôm nay
                            </h3>
                            <span class="badge-info">
                                {{ \Carbon\Carbon::parse($today)->format('d/m/Y') }}
                                <i class="bi bi-chevron-right text-xs" aria-hidden="true"></i>
                            </span>
                        </div>

                        @foreach($todaySchedules as $schedule)
                            @php
                                // effectiveShift(): ca linh hoạt (shift_id null) dựng Shift tạm từ custom_*.
                                $shift = $schedule->effectiveShift();
                                $shiftName = $schedule->shift?->name ?? 'Ca linh hoạt';
                                $timeRange = $shift ? substr($shift->start_time, 0, 5) . ' – ' . substr($shift->end_time, 0, 5) : '—';
                                // Lượt chấm công của ĐÚNG ca này (không dùng chung 1 log/ngày).
                                $todayLog = $scheduleLogs[$schedule->id] ?? null;

                                if ($todayLog && $todayLog->check_in_at && $todayLog->check_out_at) {
                                    $statusLabel = 'Đã hoàn thành';
                                    $statusCls = $attBadge['done'];
                                } elseif ($todayLog && $todayLog->check_in_at) {
                                    $statusLabel = 'Đang trong ca';
                                    $statusCls = $attBadge['active'];
                                } else {
                                    $statusLabel = 'Sắp tới';
                                    $statusCls = $attBadge['upcoming'];
                                }
                            @endphp

                            <div class="mb-3 last:mb-0 border-b border-slate-100 dark:border-slate-700 pb-3 last:border-b-0 last:pb-0">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <h4 class="text-sm font-semibold text-slate-800 dark:text-slate-100 flex items-center gap-1.5">
                                            @if($shift?->isWfh())
                                                <i class="bi bi-house-door text-slate-500 dark:text-slate-400" aria-hidden="true"></i>
                                            @endif
                                            <span>{{ $shiftName }}</span>
                                        </h4>
                                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">Ca: {{ $timeRange }}</p>
                                    </div>
                                    <span class="{{ $statusCls }}">{{ $statusLabel }}</span>
                                </div>

                                @if($todayLog && ($todayLog->check_in_at || $todayLog->check_out_at))
                                    <div class="grid grid-cols-2 gap-2 mt-2 pt-2 border-t border-slate-100 dark:border-slate-700 text-xs">
                                        <div>
                                            <span class="text-slate-500 dark:text-slate-400 block uppercase tracking-wide">Vào ca</span>
                                            <span class="font-semibold text-slate-700 dark:text-slate-300 mt-0.5 block tabular-nums">
                                                {{ $todayLog->check_in_at?->format('H:i') ?? '—' }}
                                                @if($todayLog->late_minutes > 0)
                                                    <span class="text-[color:var(--color-status-pending-text)] font-medium">(trễ {{ $todayLog->late_minutes }}p)</span>
                                                @endif
                                            </span>
                                        </div>
                                        <div>
                                            <span class="text-slate-500 dark:text-slate-400 block uppercase tracking-wide">Ra ca</span>
                                            <span class="font-semibold text-slate-700 dark:text-slate-300 mt-0.5 block tabular-nums">
                                                {{ $todayLog->check_out_at?->format('H:i') ?? '—' }}
                                                @if($todayLog->early_minutes > 0)
                                                    <span class="text-[color:var(--color-status-pending-text)] font-medium">(sớm {{ $todayLog->early_minutes }}p)</span>
                                                @endif
                                            </span>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        @endforeach

                        @foreach($todayLeaves as $leave)
                            <div class="{{ !$loop->first ? 'mt-3 pt-3 border-t border-slate-100 dark:border-slate-700' : '' }}">
                                <div class="flex items-center justify-between gap-2">
                                    <h4 class="text-sm font-semibold text-slate-700 dark:text-slate-200 flex items-center gap-1.5"><i class="bi bi-airplane" aria-hidden="true"></i> Nghỉ phép</h4>
                                    <span class="badge-info">{{ $leave->typeLabel() }}</span>
                                </div>
                                @if($leave->reason)
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 bg-slate-50 dark:bg-slate-900/30 p-2 rounded-lg">Lý do: {{ $leave->reason }}</p>
                                @endif
                            </div>
                        @endforeach
                    </a>
                @endif

                <!-- Monthly Summary Cards Grid -->
                @php
                    // Nhân viên part_time trả lương theo giờ nên chỉ theo dõi "Giờ làm" — "Tính công"
                    // (quy đổi giờ làm sang công theo giờ chuẩn ca fulltime) không áp dụng cho họ.
                    $isPartTime = $employee->employment_type === 'part_time';
                @endphp
                <div class="grid {{ $isPartTime ? 'grid-cols-2' : 'grid-cols-3' }} gap-2.5">
                    <div class="card p-3 text-center">
                        <span class="text-xs text-slate-500 dark:text-slate-400 uppercase tracking-wider block">Giờ làm</span>
                        <span class="text-base font-semibold text-slate-800 dark:text-white mt-1 block tabular-nums">{{ $summary['worked_hours'] }}h</span>
                    </div>
                    @unless($isPartTime)
                        <div class="card p-3 text-center">
                            <span class="text-xs text-slate-500 dark:text-slate-400 uppercase tracking-wider block">Tính công</span>
                            <span class="text-base font-semibold text-pcrm-600 dark:text-pcrm-400 mt-1 block tabular-nums">{{ $summary['cong'] }}</span>
                        </div>
                    @endunless
                    <div class="card p-3 text-center">
                        <span class="text-xs text-slate-500 dark:text-slate-400 uppercase tracking-wider block">Ngày công</span>
                        <span class="text-base font-semibold text-slate-800 dark:text-white mt-1 block tabular-nums">{{ $summary['days_worked'] }}d</span>
                    </div>
                </div>

                <!-- Toggle Tab Switcher -->
                <div class="flex p-1 rounded-xl bg-slate-200 dark:bg-slate-900">
                    <button type="button" id="toggleAllDays" onclick="filterSchedules('all')" class="flex-1 py-3 px-4 rounded-lg text-sm font-semibold text-center bg-pcrm-600 text-white shadow-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pcrm-600">
                        Tất cả ngày
                    </button>
                    <button type="button" id="toggleWorkDays" onclick="filterSchedules('work')" class="flex-1 py-3 px-4 rounded-lg text-sm font-medium text-center text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pcrm-600">
                        Chỉ ngày làm việc
                    </button>
                </div>

                <!-- Mobile Schedule Cards List -->
                <div class="space-y-3" id="mobileScheduleContainer">
                    @foreach($daysInMonth as $dateStr => $dayData)
                        @php
                            $date = $dayData['date'];
                            $schedules = $dayData['schedules'];
                            $leaves = $dayData['leaves'];
                            $hasWork = $schedules->isNotEmpty() || $leaves->isNotEmpty();

                            $dowMap = [1 => 'T2', 2 => 'T3', 3 => 'T4', 4 => 'T5', 5 => 'T6', 6 => 'T7', 0 => 'CN'];
                            $dow = $dowMap[$date->dayOfWeekIso % 7];
                            $isWeekend = $date->isWeekend();
                            $isToday = $dateStr === $today;
                        @endphp

                        <div class="date-card card p-4 flex items-start gap-4 {{ !$hasWork ? 'date-card-off opacity-60' : '' }} {{ $isToday ? 'ring-2 ring-pcrm-500/50' : '' }}" data-has-work="{{ $hasWork ? 'true' : 'false' }}">
                            <!-- Date Stamp Left -->
                            <div class="flex flex-col items-center justify-center w-11 h-11 rounded-xl flex-shrink-0 {{ $isToday ? 'bg-pcrm-600 text-white' : ($isWeekend ? 'bg-[var(--color-status-pending-bg)] text-[color:var(--color-status-pending-text)] border border-[var(--color-status-pending-border)]' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700') }}">
                                <span class="text-xs font-semibold uppercase">{{ $dow }}</span>
                                <span class="text-sm font-semibold tabular-nums">{{ $date->day }}</span>
                            </div>

                            <!-- Right Details -->
                            <div class="flex-1 min-w-0">
                                @if($schedules->isNotEmpty())
                                    @foreach($schedules as $schedule)
                                        @php
                                            $shift = $schedule->effectiveShift();
                                            $shiftName = $schedule->shift?->name ?? 'Ca linh hoạt';
                                            $timeRange = $shift ? substr($shift->start_time, 0, 5) . ' – ' . substr($shift->end_time, 0, 5) : '—';
                                            // Lượt chấm công của ĐÚNG ca này (ngày đa ca: mỗi ca 1 lượt riêng).
                                            $log = $scheduleLogs[$schedule->id] ?? null;

                                            if ($log && $log->check_in_at && $log->check_out_at) {
                                                $statusLabel = 'Đã hoàn thành';
                                                $statusCls = $attBadge['done'];
                                            } elseif ($log && $log->check_in_at) {
                                                $statusLabel = 'Đang trong ca';
                                                $statusCls = $attBadge['active'];
                                            } elseif ($dateStr < $today) {
                                                $statusLabel = 'Chưa chấm công';
                                                $statusCls = $attBadge['missed'];
                                            } else {
                                                $statusLabel = 'Sắp tới';
                                                $statusCls = $attBadge['upcoming'];
                                            }
                                        @endphp

                                        <div class="mb-3 last:mb-0 border-b border-slate-100 dark:border-slate-700 pb-3 last:border-b-0 last:pb-0">
                                            <div class="flex items-start justify-between gap-2">
                                                <div>
                                                    <h4 class="text-sm font-semibold text-slate-800 dark:text-slate-100 flex items-center gap-1.5">
                                                        @if($shift?->isWfh())
                                                            <i class="bi bi-house-door text-slate-500 dark:text-slate-400" aria-hidden="true"></i>
                                                        @endif
                                                        <span>{{ $shiftName }}</span>
                                                    </h4>
                                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">Ca: {{ $timeRange }}</p>
                                                </div>
                                                <span class="{{ $statusCls }}">{{ $statusLabel }}</span>
                                            </div>

                                            @if($log && ($log->check_in_at || $log->check_out_at))
                                                <div class="grid grid-cols-2 gap-2 mt-2 pt-2 border-t border-slate-100 dark:border-slate-700 text-xs">
                                                    <div>
                                                        <span class="text-slate-500 dark:text-slate-400 block uppercase tracking-wide">Vào ca</span>
                                                        <span class="font-semibold text-slate-700 dark:text-slate-300 mt-0.5 block tabular-nums">
                                                            {{ $log->check_in_at?->format('H:i') ?? '—' }}
                                                            @if($log->late_minutes > 0)
                                                                <span class="text-[color:var(--color-status-pending-text)] font-medium">(trễ {{ $log->late_minutes }}p)</span>
                                                            @endif
                                                        </span>
                                                    </div>
                                                    <div>
                                                        <span class="text-slate-500 dark:text-slate-400 block uppercase tracking-wide">Ra ca</span>
                                                        <span class="font-semibold text-slate-700 dark:text-slate-300 mt-0.5 block tabular-nums">
                                                            {{ $log->check_out_at?->format('H:i') ?? '—' }}
                                                            @if($log->early_minutes > 0)
                                                                <span class="text-[color:var(--color-status-pending-text)] font-medium">(sớm {{ $log->early_minutes }}p)</span>
                                                            @endif
                                                        </span>
                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                @elseif($leaves->isNotEmpty())
                                    @foreach($leaves as $leave)
                                        <div>
                                            <div class="flex items-center justify-between gap-2">
                                                <h4 class="text-sm font-semibold text-slate-700 dark:text-slate-200 flex items-center gap-1.5"><i class="bi bi-airplane" aria-hidden="true"></i> Nghỉ phép</h4>
                                                <span class="badge-info">{{ $leave->typeLabel() }}</span>
                                            </div>
                                            @if($leave->reason)
                                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 bg-slate-50 dark:bg-slate-900/30 p-2 rounded-lg">Lý do: {{ $leave->reason }}</p>
                                            @endif
                                        </div>
                                    @endforeach
                                @else
                                    <div class="flex items-center justify-between">
                                        <span class="text-sm text-slate-500 dark:text-slate-400 italic">Ngày nghỉ (Off)</span>
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-300 dark:bg-slate-600" aria-hidden="true"></span>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <!-- Custom Mobile Filter Script -->
                <script>
                function filterSchedules(mode) {
                    const container = document.getElementById('mobileScheduleContainer');
                    const allDaysBtn = document.getElementById('toggleAllDays');
                    const workDaysBtn = document.getElementById('toggleWorkDays');

                    const activeCls = "flex-1 py-3 px-4 rounded-lg text-sm font-semibold text-center bg-pcrm-600 text-white shadow-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pcrm-600";
                    const inactiveCls = "flex-1 py-3 px-4 rounded-lg text-sm font-medium text-center text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pcrm-600";

                    if (mode === 'work') {
                        // Hide days with no work
                        const offCards = container.querySelectorAll('.date-card-off');
                        offCards.forEach(card => card.classList.add('hidden'));

                        // Toggle button styling
                        workDaysBtn.className = activeCls;
                        allDaysBtn.className = inactiveCls;
                    } else {
                        // Show all days
                        const allCards = container.querySelectorAll('.date-card');
                        allCards.forEach(card => card.classList.remove('hidden'));

                        // Toggle button styling
                        allDaysBtn.className = activeCls;
                        workDaysBtn.className = inactiveCls;
                    }
                }
                </script>

                <!-- Legend / Notes Section for Mobile -->
                <div class="card p-4 flex flex-col gap-4 text-xs text-slate-600 dark:text-slate-300">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 mr-2">Phân loại ca:</span>
                        <span class="badge-neutral"><span class="w-2 h-2 rounded-full bg-pcrm-500 block" aria-hidden="true"></span> Ca thường</span>
                        <span class="badge-neutral"><span class="w-2 h-2 rounded-full bg-slate-400 block" aria-hidden="true"></span> Nghỉ phép</span>
                        <span class="badge-neutral"><i class="bi bi-house-door" aria-hidden="true"></i> WFH</span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 mr-2">Chấm công:</span>
                        <span class="badge-success"><i class="bi bi-check2" aria-hidden="true"></i> Đủ công</span>
                        <span class="badge-warning"><i class="bi bi-alarm" aria-hidden="true"></i> Trễ/sớm</span>
                        <span class="badge-info"><i class="bi bi-hourglass-split" aria-hidden="true"></i> Đang trong ca</span>
                        <span class="badge-danger"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Chưa chấm công</span>
                    </div>
                </div>

            @else
                {{-- DESKTOP VIEW: FullCalendar --}}
                <div class="card p-3 sm:p-5">
                    <!-- Calendar mount container -->
                    <div id="workCalendar" class="w-full"></div>

                    <!-- Legend / Notes Section -->
                    <div class="mt-6 pt-5 border-t border-slate-200 dark:border-slate-700 flex flex-col gap-4 text-sm text-slate-600 dark:text-slate-300">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 mr-2">Phân loại ca:</span>
                            <span class="badge-neutral"><span class="w-2.5 h-2.5 rounded-full bg-pcrm-500 block" aria-hidden="true"></span> Ca thường</span>
                            <span class="badge-neutral"><span class="w-2.5 h-2.5 rounded-full bg-slate-400 block" aria-hidden="true"></span> Nghỉ phép</span>
                            <span class="badge-neutral"><i class="bi bi-house-door" aria-hidden="true"></i> Làm từ xa (WFH)</span>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 mr-2">Chấm công:</span>
                            <span class="badge-success"><i class="bi bi-check2" aria-hidden="true"></i> Đủ công</span>
                            <span class="badge-warning"><i class="bi bi-alarm" aria-hidden="true"></i> Trễ / sớm</span>
                            <span class="badge-info"><i class="bi bi-hourglass-split" aria-hidden="true"></i> Đang trong ca</span>
                            <span class="badge-danger"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Chưa chấm công</span>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection

@push('modals')
    <div id="shiftDetailModal" class="hidden fixed inset-0 bg-black/50 z-50 items-center justify-center p-2 sm:p-4"
         onclick="if(event.target===this) closeModal('shiftDetailModal')">
        <div class="pcrm-dialog max-w-sm" role="dialog" aria-modal="true" aria-labelledby="shiftDetailDate">
            <div class="pcrm-dialog-head">
                <span class="pcrm-dialog-icon icon-chip-primary" aria-hidden="true"><i class="bi bi-calendar-check"></i></span>
                <div class="min-w-0 flex-1">
                    <h3 id="shiftDetailDate" class="pcrm-dialog-title truncate"></h3>
                </div>
                <button type="button" aria-label="Đóng" onclick="closeModal('shiftDetailModal')" class="pcrm-dialog-close">
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </div>

            <div class="pcrm-dialog-body">
                <div class="flex items-start justify-between gap-2 mb-1.5">
                    <p id="shiftDetailName" class="font-semibold text-slate-800 dark:text-slate-100 leading-snug"></p>
                    <span id="shiftDetailStatusBadge" class="whitespace-nowrap flex-shrink-0"></span>
                </div>
                <p id="shiftDetailTime" class="text-sm text-slate-500 dark:text-slate-400 mb-4 tabular-nums"></p>

                <div id="shiftDetailAttendance" class="grid grid-cols-2 gap-3">
                    <div class="rounded-xl border border-slate-200 dark:border-slate-700 p-3 bg-slate-50 dark:bg-slate-900/20">
                        <p class="text-xs text-slate-500 dark:text-slate-400 uppercase mb-1">Check-in</p>
                        <p id="shiftDetailCheckIn" class="font-semibold text-slate-800 dark:text-slate-100 text-sm tabular-nums">—</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 dark:border-slate-700 p-3 bg-slate-50 dark:bg-slate-900/20">
                        <p class="text-xs text-slate-500 dark:text-slate-400 uppercase mb-1">Check-out</p>
                        <p id="shiftDetailCheckOut" class="font-semibold text-slate-800 dark:text-slate-100 text-sm tabular-nums">—</p>
                    </div>
                </div>

                <p id="shiftDetailLeaveReason" class="hidden text-sm text-slate-600 dark:text-slate-300 mt-3 p-2.5 bg-slate-50 dark:bg-slate-900/40 rounded-xl"></p>
            </div>
        </div>
    </div>
@endpush

@push('scripts')
@if (!$isMobileDevice)
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6/index.global.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6/locales-all.global.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var calendarEl = document.getElementById('workCalendar');

    var calendar = new FullCalendar.Calendar(calendarEl, {
        locale: 'vi',
        timeZone: 'local',
        initialView: 'dayGridMonth',
        height: 'auto',
        firstDay: 1, // Start on Monday
        headerToolbar: {
            left: 'today prev,next title',
            center: '',
            right: 'dayGridMonth,listMonth'
        },
        buttonText: { 
            today: 'Hôm nay',
            month: 'Tháng',
            list: 'Danh sách'
        },
        events: '{{ route('my-schedule.events') }}',
        eventClick: function (arg) {
            var props = arg.event.extendedProps;
            var dateLabel = arg.event.start.toLocaleDateString('vi-VN', {
                weekday: 'long', day: '2-digit', month: '2-digit', year: 'numeric',
            });
            document.getElementById('shiftDetailDate').textContent = dateLabel;

            var nameEl          = document.getElementById('shiftDetailName');
            var timeEl          = document.getElementById('shiftDetailTime');
            var badgeEl         = document.getElementById('shiftDetailStatusBadge');
            var attendanceBox   = document.getElementById('shiftDetailAttendance');
            var checkInEl       = document.getElementById('shiftDetailCheckIn');
            var checkOutEl      = document.getElementById('shiftDetailCheckOut');
            var leaveReasonEl   = document.getElementById('shiftDetailLeaveReason');

            if (props.type === 'leave') {
                nameEl.textContent = arg.event.title;
                timeEl.textContent = '';
                badgeEl.textContent = '';
                badgeEl.className = '';
                attendanceBox.classList.add('hidden');
                leaveReasonEl.textContent = props.reason ? 'Lý do: ' + props.reason : 'Không có ghi chú';
                leaveReasonEl.classList.remove('hidden');
                openModal('shiftDetailModal');
                return;
            }

            var statusMap = {
                completed:   { label: 'Đã hoàn thành',   cls: 'badge-success' },
                in_progress: { label: 'Đang trong ca',    cls: 'badge-info' },
                missed:      { label: 'Chưa chấm công',   cls: 'badge-danger' },
                upcoming:    { label: 'Sắp tới',          cls: 'badge-neutral' },
            };
            var status = statusMap[props.attendanceStatus] || statusMap.upcoming;

            nameEl.textContent = arg.event.title;
            timeEl.textContent = 'Ca: ' + props.timeRange + (props.wfh ? ' · Làm việc từ xa (WFH)' : '');
            badgeEl.textContent = status.label;
            badgeEl.className = 'whitespace-nowrap flex-shrink-0 ' + status.cls;

            checkInEl.textContent = props.checkInAt
                ? props.checkInAt + (props.lateMinutes > 0 ? ' (trễ ' + props.lateMinutes + 'p)' : '')
                : '—';
            checkOutEl.textContent = props.checkOutAt
                ? props.checkOutAt + (props.earlyMinutes > 0 ? ' (sớm ' + props.earlyMinutes + 'p)' : '')
                : '—';
            attendanceBox.classList.remove('hidden');
            leaveReasonEl.classList.add('hidden');

            openModal('shiftDetailModal');
        },
        eventContent: function (arg) {
            var props = arg.event.extendedProps;

            var wrapper = document.createElement('div');
            wrapper.className = 'wc-event-chip';
            var dot = document.createElement('span');
            dot.className = 'wc-event-dot';
            dot.setAttribute('aria-hidden', 'true');
            wrapper.appendChild(dot);

            if (props.type === 'shift') {
                var timeEl = document.createElement('span');
                timeEl.className = 'wc-event-time';
                timeEl.textContent = arg.view.type === 'listMonth' ? (props.timeRange || '') : (props.timeRange || '').split('–')[0];
                wrapper.appendChild(timeEl);
            }

            var titleEl = document.createElement('span');
            titleEl.className = 'wc-event-title';
            titleEl.textContent = (props.wfh ? '⌂ ' : '') + arg.event.title.replace('✈ ', '').replace('🏠 ', '').split(' (')[0];
            wrapper.appendChild(titleEl);

            return { domNodes: [wrapper] };
        },
        eventDidMount: function (info) {
            var props = info.event.extendedProps;
            
            if (info.event.borderColor) {
                info.el.style.setProperty('--wc-event-color', info.event.borderColor);
            }
            
            var lines = [info.event.title];

            if (props.type === 'leave' && props.reason) {
                lines.push(props.reason);
            }
            if (props.type === 'shift') {
                if (props.checkInAt) {
                    lines.push('Check-in: ' + props.checkInAt + (props.lateMinutes > 0 ? ' (trễ ' + props.lateMinutes + ' phút)' : ''));
                }
                if (props.checkOutAt) {
                    lines.push('Check-out: ' + props.checkOutAt + (props.earlyMinutes > 0 ? ' (sớm ' + props.earlyMinutes + ' phút)' : ''));
                }
                if (props.attendanceStatus === 'missed') {
                    lines.push('Chưa có dữ liệu chấm công cho ngày này');
                }
            }

            info.el.setAttribute('title', lines.join('\n'));
        },
    });

    calendar.render();
});
</script>
@endif
@endpush
