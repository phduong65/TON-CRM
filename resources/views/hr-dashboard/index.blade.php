@extends('layouts.admin')

@section('title', 'Bảng điều hành nhân sự')
@section('page-title', 'Bảng điều hành nhân sự')
@section('breadcrumb', 'Nhân sự')
@section('page-subtitle', 'Theo dõi nhân sự, công việc và chấm công tại một nơi')

@section('page-actions')
    <form method="GET" action="{{ route('hr-dashboard.index') }}" class="grid max-w-[calc(100vw-2rem)] grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-2 sm:flex sm:max-w-none sm:items-center" id="hrd-filter">
        <div class="min-w-0 @if($branches->isEmpty()) col-span-2 @endif"><label for="hrdMonth" class="sr-only">Tháng</label><input id="hrdMonth" type="month" name="month" value="{{ $month->format('Y-m') }}" class="form-input h-10 w-full text-sm" onchange="this.form.submit()"></div>
        @if($branches->isNotEmpty())<div class="min-w-0"><label for="hrdBranch" class="sr-only">Chi nhánh</label><select id="hrdBranch" name="branch_id" class="form-input h-10 w-full text-sm sm:w-auto" onchange="this.form.submit()"><option value="">Tất cả chi nhánh</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branchId === $b->id)>{{ $b->name }}</option>@endforeach</select></div>@endif
        <input type="hidden" name="range" value="{{ $range }}">@if($payrollDemo ?? false)<input type="hidden" name="demo_payroll" value="1">@endif<noscript><button type="submit" class="btn-secondary col-span-2">Lọc</button></noscript>
    </form>
@endsection

@section('content')
    @php
        $dashboardQuery = array_filter(['month' => $month->format('Y-m'), 'branch_id' => $branchId, 'range' => $range]);
    @endphp
    <div class="grid min-w-0 gap-4 lg:gap-5">
        <div class="min-w-0">@include('hr-dashboard.partials.greeting')</div>
        <section class="min-w-0" aria-labelledby="hrd-kpis-title">@include('hr-dashboard.partials.kpis')</section>
        <div class="grid min-w-0 items-stretch gap-4 xl:grid-cols-2">
            <div class="min-w-0">@include('hr-dashboard.partials.overview-events')</div>
            <div class="min-w-0">@include('hr-dashboard.partials.overview-urgent')</div>
        </div>
        <div class="grid min-w-0 items-stretch gap-4 @if($payroll !== null) xl:grid-cols-2 @endif">
            <div class="min-w-0">@include('hr-dashboard.partials.attendance-calendar')</div>
            @if($payroll !== null)<div class="min-w-0">@include('hr-dashboard.partials.payroll')</div>@endif
        </div>
    </div>
@endsection
