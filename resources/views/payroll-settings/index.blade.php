@extends('layouts.admin')

@section('title', 'Thiết lập tính lương')
@section('page-title', 'Thiết lập tính lương')
@section('page-subtitle', 'Khoản lương, tham số theo luật có hiệu lực theo ngày và cài đặt từng chi nhánh')
@section('breadcrumb', 'Nhân sự / Thiết lập tính lương')

@section('page-actions')
@if($tab === 'components')
    @if($manages(null, 'edit-payroll-settings') || $branches->contains(fn ($b) => $manages($b->id, 'edit-payroll-settings')))
    <button type="button" class="btn-primary" onclick="openModal('create-payroll-component')"><i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm khoản lương</button>
    @endif
@elseif($tab === 'parameters')
    @can('edit-payroll-settings')
    <button type="button" class="btn-primary" onclick="openCreatePayrollParameter(null, null)"><i class="bi bi-plus-lg" aria-hidden="true"></i> Tạo phiên bản tham số</button>
    @endcan
@endif
@endsection

@section('content')
@php
    $tabs = [
        'components' => ['Khoản lương', 'bi-wallet2', 'Phụ cấp, thưởng và các khoản khấu trừ', 'bg-pcrm-800'],
        'parameters' => ['Tham số theo luật', 'bi-journal-check', 'Giá trị, căn cứ và ngày hiệu lực', 'bg-amber-800'],
        'branches' => ['Cài đặt chi nhánh', 'bi-building-gear', 'Ngày công chuẩn và quy tắc duyệt lương', 'bg-emerald-800'],
    ];
@endphp

@include('payroll.partials.unverified-banner')

<nav class="mb-5 grid gap-3 md:grid-cols-3" aria-label="Nhóm thiết lập tính lương">
    @foreach($tabs as $key => $t)
    <a href="{{ route('payroll-settings.index', array_filter(['tab' => $key, 'branch' => $branchId, 'date' => $date !== today()->toDateString() ? $date : null])) }}"
       @if($tab === $key) aria-current="page" @endif
       class="{{ $t[3] }} block rounded-2xl p-5 text-white transition hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-pcrm-500 focus-visible:ring-offset-2 {{ $tab === $key ? 'ring-2 ring-pcrm-500 ring-offset-2 dark:ring-offset-slate-900' : '' }}">
        <div class="flex items-start justify-between gap-3"><div class="min-w-0"><p class="text-base font-bold text-white">{{ $t[0] }}</p><p class="mt-2 text-xs leading-relaxed text-white/85">{{ $t[2] }}</p></div><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi {{ $t[1] }}" aria-hidden="true"></i></span></div>
        <p class="mt-4 text-xs font-semibold text-white/85">{{ $tab === $key ? 'Đang xem' : 'Xem thiết lập' }} <i class="bi {{ $tab === $key ? 'bi-check2' : 'bi-arrow-right' }}" aria-hidden="true"></i></p>
    </a>
    @endforeach
</nav>

<details class="group mb-5 overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800">
    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-4 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-pcrm-500 sm:px-6">
        <span class="flex items-center gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-slate-700 dark:text-pcrm-200"><i class="bi bi-book" aria-hidden="true"></i></span><span><span class="block text-sm font-bold text-slate-900 dark:text-white">Hướng dẫn thiết lập tính lương</span><span class="mt-1 block text-xs text-slate-500 dark:text-slate-400">Cách sử dụng từng nhóm và kiểm tra trước khi duyệt lương</span></span></span>
        <i class="bi bi-chevron-down text-slate-400 transition group-open:rotate-180" aria-hidden="true"></i>
    </summary>
    <div class="grid gap-4 border-t border-slate-100 px-5 py-5 text-sm leading-relaxed text-slate-600 dark:border-slate-700 dark:text-slate-300 md:grid-cols-2 sm:px-6">
        <div><p class="font-bold text-slate-900 dark:text-white">1. Thiết lập chi nhánh</p><p class="mt-1">Chọn vùng lương, cách xác định ngày công chuẩn và số giờ chuẩn. Kiểm tra các tùy chọn xác nhận bảng công, người duyệt riêng và phụ cấp làm đêm.</p></div>
        <div><p class="font-bold text-slate-900 dark:text-white">2. Khai báo khoản lương</p><p class="mt-1">Tạo hoặc sửa khoản phụ cấp, thưởng, khấu trừ; chọn cách tính, phạm vi và quy định thuế, bảo hiểm. Khoản đang dùng của chi nhánh được ưu tiên khi trùng mã với khoản toàn hệ thống.</p></div>
        <div><p class="font-bold text-slate-900 dark:text-white">3. Kiểm tra tham số theo luật</p><p class="mt-1">Chọn chi nhánh và ngày để xem giá trị có hiệu lực. Bản riêng của chi nhánh được ưu tiên; nếu không có, hệ thống dùng bản toàn hệ thống. Khi thay đổi, nhập căn cứ và ngày hiệu lực cho phiên bản phù hợp.</p></div>
        <div><p class="font-bold text-slate-900 dark:text-white">4. Xác nhận và duyệt kỳ lương</p><p class="mt-1">Người có quyền xác nhận cần đối chiếu tham số. Nếu kỳ lương dùng tham số chưa xác nhận, khi chốt cần ghi nhận chấp nhận rủi ro và hệ thống chưa cho duyệt đến khi các tham số đó được xác nhận.</p></div>
        <p class="md:col-span-2 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600 dark:bg-slate-900/40 dark:text-slate-300">Phiên bản tham số đã dùng cho kỳ lương đã chốt không thể sửa hoặc xóa; hãy tạo phiên bản mới với ngày hiệu lực khác. {{ $separateVerifier ? 'Người xác nhận phải khác người tạo và người sửa gần nhất.' : 'Việc tách người xác nhận phụ thuộc cài đặt hệ thống.' }}</p>
    </div>
</details>

@if($tab !== 'branches')
<form method="GET" action="{{ route('payroll-settings.index') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4 sm:px-5">
    <input type="hidden" name="tab" value="{{ $tab }}">
    <div class="min-w-48"><label for="ps-branch" class="form-label">Chi nhánh</label>
        <select class="form-input" id="ps-branch" name="branch"><option value="">{{ $tab === 'parameters' ? 'Toàn hệ thống' : 'Tất cả' }}</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branchId === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    @if($tab === 'parameters')
    <div><label for="ps-date" class="form-label">Xem giá trị có hiệu lực tại ngày</label><input type="date" class="form-input" id="ps-date" name="date" value="{{ $date }}"></div>
    @endif
    <button class="btn-primary" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i> Xem</button>
</form>
@endif

@if($tab === 'components')
    @include('payroll-settings.partials.components-table')
@elseif($tab === 'parameters')
    @include('payroll-settings.partials.parameters-table')
@else
    @include('payroll-settings.partials.branches-table')
@endif

@include('payroll-settings.partials.component-create-modal')
@include('payroll-settings.partials.component-edit-modal')
@include('payroll-settings.partials.component-delete-modal')
@include('payroll-settings.partials.parameter-create-modal')
@include('payroll-settings.partials.parameter-edit-modal')
@include('payroll-settings.partials.parameter-verify-modal')
@include('payroll-settings.partials.parameter-delete-modal')
@include('payroll-settings.partials.branch-settings-modal')
@include('payroll-settings.partials.script')
@include('hr.partials.modal-script')
@endsection
