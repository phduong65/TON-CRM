@extends('layouts.admin')
@section('title', 'Nhập và xuất dữ liệu')
@section('page-title', 'Nhập và xuất dữ liệu')
@section('breadcrumb', 'Hệ thống / Nhập và xuất dữ liệu')
@section('page-subtitle', 'Chọn nội dung cần nhập hoặc xuất và thực hiện tại trang tương ứng')
@section('content')
@php
    $user = auth()->user();
    $groups = [
        ['title' => 'Chấm công & lịch làm việc', 'description' => 'Dữ liệu chấm công, xếp ca và vi phạm liên quan.', 'icon' => 'bi-calendar-week', 'color' => 'bg-blue-800', 'items' => [
            ['Nhập vi phạm chấm công', 'Tải file đi trễ, về sớm; xem trước trước khi tạo phiếu phạt.', 'attendance-import.upload', 'Nhập dữ liệu', $user->can('import-attendance')],
            ['Báo cáo chấm công', 'Xuất danh sách hoặc bảng chấm công theo kỳ và bộ lọc.', 'attendance-logs.index', 'Mở báo cáo', $user->can('view-attendance') && $user->can('export-attendance')],
            ['Lịch xếp ca', 'Xuất dữ liệu lịch ca theo khoảng thời gian và bộ lọc.', 'shift-schedules.index', 'Mở xếp ca', $user->can('view-shift-schedules') && $user->can('export-shift-schedules')],
        ]],
        ['title' => 'Hồ sơ & tài sản', 'description' => 'Nhập, xuất thông tin hợp đồng và tài sản.', 'icon' => 'bi-folder2-open', 'color' => 'bg-emerald-800', 'items' => [
            ['Hợp đồng nhân sự', 'Nhập từ file mẫu hoặc xuất danh sách hợp đồng.', 'hr-contracts.index', 'Mở hợp đồng', $user->can('view-employee-contracts')],
            ['Thiết bị & tài sản', 'Nhập theo file mẫu hoặc xuất danh sách tài sản.', 'assets.index', 'Mở tài sản', $user->can('view-assets') && ($user->can('create-assets') || $user->can('export-assets'))],
            ['Xác nhận tài liệu', 'Chọn tài liệu để xuất danh sách đã xác nhận.', 'hr-documents.index', 'Mở tài liệu', $user->can('view-documents') && $user->can('export-document-receipts')],
            ['Xác nhận thông báo', 'Chọn thông báo để xuất danh sách đã xác nhận.', 'hr-announcements.index', 'Mở thông báo', $user->can('view-announcements') && $user->can('export-announcement-receipts')],
        ]],
        ['title' => 'Lương, bảo hiểm & công việc', 'description' => 'Xuất báo cáo và nhập dữ liệu theo từng nghiệp vụ.', 'icon' => 'bi-file-earmark-bar-graph', 'color' => 'bg-indigo-800', 'items' => [
            ['Bảng lương', 'Chọn kỳ lương để nhập dữ liệu hoặc xuất bảng lương.', 'payroll.index', 'Mở bảng lương', $user->can('view-payroll') && ($user->can('calculate-payroll') || $user->can('export-payroll'))],
            ['Cơ cấu nhân sự', 'Chọn bảng cơ cấu để xuất dữ liệu.', 'payroll-staffing.index', 'Mở cơ cấu', $user->can('view-payroll-staffing') && $user->can('export-payroll')],
            ['Bảng chi lương', 'Chọn đợt chi để xuất dữ liệu thanh toán.', 'payouts.index', 'Mở bảng chi', $user->can('view-payouts') && $user->can('export-payouts')],
            ['Bảo hiểm xã hội', 'Xuất danh sách đóng bảo hiểm theo bộ lọc.', 'insurance.index', 'Mở bảo hiểm', $user->can('view-insurance') && $user->can('export-insurance')],
            ['Việc cần xử lý', 'Xuất danh sách công việc theo điều kiện lọc.', 'hr-inbox.index', 'Mở danh sách', $user->can('view-hr-inbox') && $user->can('export-hr-inbox')],
        ]],
        ['title' => 'Kết nối dữ liệu', 'description' => 'Đồng bộ dữ liệu từ nguồn được cấu hình.', 'icon' => 'bi-arrow-repeat', 'color' => 'bg-slate-700', 'items' => [
            ['Google Sheets', 'Kiểm tra kết nối và nhập dữ liệu từ bảng tính đã thiết lập.', 'google-sheets.index', 'Mở Google Sheets', $user->can('manage-settings')],
        ]],
    ];
    $hasAnyTransferItem = collect($groups)->flatMap(fn ($group) => $group['items'])->contains(fn ($item) => $item[4] && \Illuminate\Support\Facades\Route::has($item[2]));
@endphp
@if(!$hasAnyTransferItem)
    <x-empty-state mascot icon="bi-folder" title="Chưa có chức năng nhập hoặc xuất phù hợp" hint="Các chức năng sẽ hiển thị theo quyền truy cập của bạn." />
@endif
<div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
    @foreach($groups as $group)
        @php $items = collect($group['items'])->filter(fn ($item) => $item[4] && \Illuminate\Support\Facades\Route::has($item[2]))->values(); @endphp
        @if($items->isNotEmpty())
            <section class="card overflow-hidden">
                <div class="{{ $group['color'] }} flex items-center gap-3 px-5 py-4 text-white">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/15 text-lg"><i class="bi {{ $group['icon'] }}" aria-hidden="true"></i></span>
                    <div><h2 class="font-bold">{{ $group['title'] }}</h2><p class="mt-1 text-xs text-white/80">{{ $group['description'] }}</p></div>
                </div>
                <div class="divide-y divide-slate-100 dark:divide-slate-700">
                    @foreach($items as [$title, $description, $routeName, $action])
                        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                            <div class="min-w-0 flex-1"><h3 class="text-sm font-semibold text-slate-900 dark:text-white">{{ $title }}</h3><p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">{{ $description }}</p></div>
                            <a href="{{ route($routeName) }}" class="btn-secondary btn-sm whitespace-nowrap">{{ $action }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif
    @endforeach
</div>
@endsection
