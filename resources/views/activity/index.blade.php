@extends('layouts.admin')

@section('title', 'Nhật ký hoạt động')
@section('page-title', 'Nhật ký hoạt động')
@section('page-subtitle', 'Lịch sử thao tác của người dùng trên hệ thống')
@section('breadcrumb', 'Hệ thống / Nhật ký')

@php
$logBadges = [
    'penalty'            => 'badge-danger',
    'employee'           => 'badge-info',
    'user'               => 'badge-warning',
    'role'               => 'badge-neutral',
    'profile'            => 'badge-success',
    'login'              => 'badge-info',
    'appeal'             => 'badge-danger',
    'attendance'         => 'badge-success',
    'leave_request'      => 'badge-info',
    'shift_swap_request' => 'badge-info',
    'staff_request'      => 'badge-warning',
    'branch'             => 'badge-neutral',
    'report'             => 'badge-neutral',
    'shift_schedule'     => 'badge-info',
    'reward'             => 'badge-warning',
    'reward_category'    => 'badge-warning',
    'reward_type'        => 'badge-warning',
    'shift'              => 'badge-info',
    'team'               => 'badge-neutral',
];
$logLabels = [
    'penalty'            => 'Xử phạt',
    'employee'           => 'Nhân viên',
    'user'               => 'Người dùng',
    'role'               => 'Vai trò',
    'profile'            => 'Hồ sơ',
    'login'              => 'Đăng nhập',
    'appeal'             => 'Khiếu nại',
    'attendance'         => 'Chấm công',
    'leave_request'      => 'Nghỉ phép',
    'shift_swap_request' => 'Đổi ca',
    'staff_request'      => 'Yêu cầu & Phê duyệt',
    'branch'             => 'Chi nhánh',
    'report'             => 'Báo cáo',
    'shift_schedule'     => 'Xếp ca',
    'reward'             => 'Thưởng điểm',
    'reward_category'    => 'Danh mục thưởng',
    'reward_type'        => 'Loại thưởng',
    'shift'              => 'Ca làm việc',
    'team'               => 'Đội nhóm',
];
$propLabels = [
    'code'             => 'Mã',
    'name'             => 'Tên',
    'email'            => 'Email',
    'role'             => 'Vai trò',
    'violation'        => 'Vi phạm',
    'employee_name'    => 'Nhân viên',
    'employee_code'    => 'Mã NV',
    'points_deducted'  => 'Trừ điểm',
    'money_deducted'   => 'Tiền phạt',
    'members_count'    => 'Số thành viên',
    'points'           => 'Điểm',
    'position'         => 'Chức vụ',
    'branch'           => 'Chi nhánh',
    'team'             => 'Nhóm',
    'reason'           => 'Lý do',
    'approved_by'      => 'Người duyệt',
    'new_status'       => 'Trạng thái mới',
    'password_changed' => 'Đổi mật khẩu',
    'permissions_count'=> 'Số quyền',
    'ip'               => 'Địa chỉ IP',
    'device'           => 'Thiết bị',
    'location'         => 'Vị trí GPS',
];

// IP/thiết bị là dữ liệu nhạy cảm (định danh người dùng) — chỉ admin được xem trong nhật ký,
// manager/director tuy có quyền view-activity-log vẫn không thấy 2 trường này.
$actIsAdminViewer = auth()->user()?->hasRole('admin') ?? false;
$actSensitiveKeys = ['ip', 'device'];
@endphp

@section('content')
    <div class="card">
        {{-- Category tabs --}}
        <div class="px-4 pt-3 pb-2 overflow-x-auto">
            @php
                $actActiveEvent = request('event');
                $actTabQuery    = request()->except(['event', 'page']);
            @endphp
            <div class="flex items-center gap-1.5 w-max">
                <a href="{{ route('activity.log', $actTabQuery) }}"
                   class="inline-flex items-center px-3 py-1.5 rounded-full text-xs font-medium whitespace-nowrap transition-colors
                          {{ !$actActiveEvent ? 'bg-pcrm-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-700/60 dark:text-slate-300 dark:hover:bg-slate-700' }}">
                    Tất cả
                </a>
                @foreach($eventTypes as $evt)
                    <a href="{{ route('activity.log', array_merge($actTabQuery, ['event' => $evt])) }}"
                       class="inline-flex items-center px-3 py-1.5 rounded-full text-xs font-medium whitespace-nowrap transition-colors
                              {{ $actActiveEvent === $evt ? 'bg-pcrm-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-700/60 dark:text-slate-300 dark:hover:bg-slate-700' }}">
                        {{ $logLabels[$evt] ?? $evt }}
                    </a>
                @endforeach
            </div>
        </div>

        {{-- Filter bar --}}
        <div class="px-4 pb-3 border-b border-slate-100 dark:border-slate-700">
            @php
                $actFilterActive = request()->anyFilled(['search', 'event', 'date_from', 'date_to']);
            @endphp
            <form action="{{ route('activity.log') }}" method="GET">
                <input type="hidden" name="event" value="{{ request('event') }}">
                <div class="flex flex-wrap gap-2 items-end">
                    <div class="relative flex-1 basis-full sm:basis-0 min-w-[180px]">
                        <i class="bi bi-search absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                        <input type="text" name="search" aria-label="Tìm kiếm nhật ký" value="{{ request('search') }}"
                               class="form-input pl-7 h-9 text-sm w-full" placeholder="Mô tả hoặc người thực hiện...">
                    </div>
                    <div class="flex flex-wrap gap-2 items-end flex-1 sm:flex-none">
                        <div class="w-[calc(50%-0.25rem)] sm:w-auto">
                            <label for="actDateFrom" class="form-label">Từ ngày</label>
                            <input type="date" id="actDateFrom" name="date_from" value="{{ request('date_from') }}"
                                   class="form-input h-9 text-sm w-full">
                        </div>
                        <div class="w-[calc(50%-0.25rem)] sm:w-auto">
                            <label for="actDateTo" class="form-label">Đến ngày</label>
                            <input type="date" id="actDateTo" name="date_to" value="{{ request('date_to') }}"
                                   class="form-input h-9 text-sm w-full">
                        </div>
                        <button type="submit" class="btn-secondary h-9 px-4 text-sm gap-1.5 shrink-0">
                            <i class="bi bi-funnel text-xs"></i> Lọc
                        </button>
                        @if($actFilterActive)
                        <a aria-label="Xóa bộ lọc" href="{{ route('activity.log') }}" class="btn-secondary h-9 px-3 text-sm inline-flex items-center gap-1 shrink-0">
                            <i class="bi bi-x text-sm"></i>
                        </a>
                        @endif
                        <span class="text-xs text-slate-500 dark:text-slate-400 ml-auto shrink-0 pb-2">{{ $activities->total() }} kết quả</span>
                    </div>
                </div>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-container border-0 rounded-none">
                <table class="table-base">
                    <thead>
                        <tr>
                            <x-th-sort column="created_at" label="Thời gian" class="w-32" />
                            <x-th-sort column="causer" label="Người thực hiện" class="w-36" data-mcard-title />
                            <x-th-sort column="log_name" label="Phân loại" class="w-24" />
                            <x-th-sort column="description" label="Hành động & Chi tiết" />
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($activities as $log)
                        <tr class="table-tr-hover align-top">
                            <td class="table-td text-xs text-slate-500 whitespace-nowrap">
                                <span class="block">{{ $log->created_at->format('d/m/Y') }}</span>
                                <span class="text-slate-500 dark:text-slate-400">{{ $log->created_at->format('H:i:s') }}</span>
                            </td>
                            <td class="table-td">
                                <span class="text-sm font-medium text-slate-800 dark:text-slate-200">
                                    {{ $log->causer?->name ?? 'Hệ thống' }}
                                </span>
                            </td>
                            <td class="table-td">
                                @php
                                    $bc = $logBadges[$log->log_name] ?? 'badge-neutral';
                                    $bl = $logLabels[$log->log_name] ?? $log->log_name;
                                @endphp
                                <span class="badge {{ $bc }}">
                                    {{ $bl }}
                                </span>
                            </td>
                            <td class="table-td whitespace-normal min-w-[240px]">
                                <p class="text-xs text-slate-700 dark:text-slate-300 leading-snug">
                                    {{ $log->description }}
                                </p>
                                @if($log->properties->isNotEmpty())
                                <div class="mt-1.5 flex flex-wrap gap-1">
                                    @foreach($log->properties as $key => $value)
                                        @continue(in_array($key, $actSensitiveKeys) && !$actIsAdminViewer)
                                        @if(!is_array($value) && !is_null($value) && $value !== '' && $value !== 0 && $value !== '0')
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-slate-100 dark:bg-slate-700/60 text-slate-500 dark:text-slate-400">
                                            <span class="font-semibold text-slate-600 dark:text-slate-300">{{ $propLabels[$key] ?? $key }}:</span>
                                            {{ $value }}
                                        </span>
                                        @endif
                                    @endforeach
                                </div>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="4" class="table-td">
                                <x-empty-state icon="bi-clipboard2-x" title="Chưa có hoạt động nào được ghi lại" />
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($activities->hasPages())
        <div class="card-footer">
            {{ $activities->links() }}
        </div>
        @endif
    </div>
@endsection
