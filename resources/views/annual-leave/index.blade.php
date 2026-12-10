@extends('layouts.admin')

@section('title', 'Phép năm')
@section('page-title', 'Phép năm')
@section('breadcrumb', 'Ca làm việc & Chấm công / Phép năm')

@section('page-subtitle')
    Theo dõi phép được hưởng, đã dùng và còn lại của nhân viên văn phòng đủ điều kiện.
@endsection

@section('content')
    @php
        $formatDays = fn ($value) => rtrim(rtrim(number_format((float) $value, 1, '.', ','), '0'), '.');
    @endphp
    <section class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Tổng quan phép năm">
        <div class="rounded-2xl bg-pcrm-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Nhân viên đủ điều kiện</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-people" aria-hidden="true"></i></span></div><p class="mt-2 text-3xl font-bold tabular-nums">{{ number_format($rows->count()) }}</p><p class="mt-1 text-xs text-white/85">Theo bộ lọc hiện tại</p></div>
        <div class="rounded-2xl bg-slate-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Tổng phép được hưởng</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-calendar2-check" aria-hidden="true"></i></span></div><p class="mt-2 text-3xl font-bold tabular-nums">{{ $formatDays($rows->sum('entitled')) }} <span class="text-sm font-medium text-white/80">ngày</span></p><p class="mt-1 text-xs text-white/85">Phép năm {{ $year }}</p></div>
        <div class="rounded-2xl bg-amber-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Đã sử dụng</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-calendar-minus" aria-hidden="true"></i></span></div><p class="mt-2 text-3xl font-bold tabular-nums">{{ $formatDays($rows->sum('used')) }} <span class="text-sm font-medium text-white/80">ngày</span></p><p class="mt-1 text-xs text-white/85">Tổng phép đã dùng</p></div>
        <div class="rounded-2xl bg-emerald-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Phép còn lại</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-calendar-heart" aria-hidden="true"></i></span></div><p class="mt-2 text-3xl font-bold tabular-nums">{{ $formatDays($rows->sum('remaining')) }} <span class="text-sm font-medium text-white/80">ngày</span></p><p class="mt-1 text-xs text-white/85">Tổng số ngày còn lại</p></div>
    </section>
    <div class="card overflow-hidden">
        <div class="flex flex-col gap-4 border-b border-slate-100 px-5 py-4 dark:border-slate-700 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Danh sách phép năm</h2>
                    <span class="rounded-md bg-slate-100 px-2 py-1 text-xs font-semibold tabular-nums text-slate-600 dark:bg-slate-700 dark:text-slate-200">{{ number_format($rows->count()) }} nhân viên</span>
                </div>
                <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">Mỗi tháng làm việc trọn vẹn được hưởng 1 ngày, tối đa 12 ngày/năm; tính lại từ 1/1.</p>
            </div>
        </div>
        <form action="{{ route('annual-leave.index') }}" method="GET" class="flex flex-wrap items-end gap-3 border-b border-slate-100 bg-slate-50/60 px-5 py-4 dark:border-slate-700 dark:bg-slate-800/30 sm:px-6">
            <div class="min-w-0 w-full sm:flex-1 sm:min-w-48">
                <label for="annualLeaveSearch" class="mb-1 block text-xs font-medium text-slate-500 dark:text-slate-400">Tìm nhân viên</label>
                <div class="relative"><i class="bi bi-search pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-400" aria-hidden="true"></i><input id="annualLeaveSearch" type="search" name="search" value="{{ request('search') }}" placeholder="Tên, mã nhân viên..." class="form-input h-10 w-full pl-8 text-sm"></div>
            </div>
            <div class="w-[calc(50%-0.375rem)] sm:w-48">
                <label for="annualLeaveBranch" class="mb-1 block text-xs font-medium text-slate-500 dark:text-slate-400">Chi nhánh</label>
                <select id="annualLeaveBranch" name="branch_id" class="form-input h-10 w-full text-sm"><option value="">Tất cả chi nhánh</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected(request('branch_id') == $b->id)>{{ $b->name }}</option>@endforeach</select>
            </div>
            <div class="w-[calc(50%-0.375rem)] sm:w-32">
                <label for="annualLeaveYear" class="mb-1 block text-xs font-medium text-slate-500 dark:text-slate-400">Năm</label>
                <select id="annualLeaveYear" name="year" class="form-input h-10 w-full text-sm">@foreach($yearOptions as $y)<option value="{{ $y }}" @selected($year == $y)>{{ $y }}</option>@endforeach</select>
            </div>
            <div class="flex items-center gap-2"><button type="submit" class="btn-primary h-10 px-4 text-sm"><i class="bi bi-funnel" aria-hidden="true"></i> Lọc</button>@if(request()->anyFilled(['branch_id', 'search']))<a href="{{ route('annual-leave.index', ['year' => $year]) }}" class="btn-secondary h-10 px-3 text-sm">Xóa lọc</a>@endif</div>
        </form>

        <div class="card-body p-0">
            <div class="table-container border-0 rounded-none">
                <table class="table-base min-w-[760px]">
                    <thead>
                        <tr>
                            <th class="table-th">Nhân viên</th>
                            <th class="table-th">Chi nhánh / Phòng ban</th>
                            <th class="table-th text-center">Được hưởng</th>
                            <th class="table-th text-center">Đã dùng</th>
                            <th class="table-th text-center">Còn lại</th>
                            <th class="table-th">Tiến trình</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                        @php
                            $percent = $row['entitled'] > 0
                                ? min(100, round($row['used'] / $row['entitled'] * 100))
                                : 0;
                            $fmt = fn($n) => rtrim(rtrim(number_format($n, 1), '0'), '.');
                        @endphp
                        <tr class="table-tr-hover">
                            <td class="table-td">
                                <div class="flex items-center gap-2.5"><x-employee-avatar :employee="$row['employee']" size="w-9 h-9" /><div class="min-w-0"><a href="{{ route('employees.show', $row['employee']) }}" class="font-semibold text-slate-800 hover:underline dark:text-slate-100">{{ $row['employee']->name }}</a><p class="text-xs text-slate-400">{{ $row['employee']->code }}</p></div></div>
                            </td>
                            <td class="table-td text-sm">
                                {{ $row['employee']->branch?->name ?? '—' }}
                                <p class="text-xs text-slate-400">{{ $row['employee']->team?->name ?? '—' }}</p>
                            </td>
                            <td class="table-td text-center">{{ $fmt($row['entitled']) }}</td>
                            <td class="table-td text-center">{{ $fmt($row['used']) }}</td>
                            <td class="table-td text-center">
                                <span class="font-semibold {{ $row['remaining'] <= 0 ? 'text-red-500' : 'text-emerald-600 dark:text-emerald-400' }}">
                                    {{ $fmt($row['remaining']) }}
                                </span>
                            </td>
                            <td class="table-td">
                                <div class="flex items-center gap-2"><div class="w-full max-w-[140px] h-2 rounded-full bg-slate-100 dark:bg-slate-700 overflow-hidden" role="progressbar" aria-label="Tỷ lệ phép đã dùng" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}"><div class="h-full rounded-full bg-pcrm-500" style="width: {{ $percent }}%"></div></div><span class="text-xs tabular-nums text-slate-500">{{ $percent }}%</span></div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="table-td text-center py-8 text-slate-400">
                                <i class="bi bi-calendar-x text-3xl mb-2 block opacity-40"></i>
                                <p class="font-semibold text-slate-600 dark:text-slate-300">Không có nhân viên phù hợp</p><p class="mt-1 text-xs">Thử điều chỉnh bộ lọc để xem danh sách phép năm.</p>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

