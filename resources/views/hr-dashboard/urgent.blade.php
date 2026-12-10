@extends('layouts.admin')

@section('title', 'Việc cần xử lý gấp')
@section('page-title', 'Việc cần xử lý gấp')
@section('breadcrumb', 'Nhân sự')
@section('page-actions')
    <a href="{{ route('hr-dashboard.index', array_filter(['month' => $month->format('Y-m'), 'branch_id' => $branchId, 'range' => $range])) }}" class="btn-secondary"><i class="bi bi-arrow-left" aria-hidden="true"></i> Bảng điều hành</a>
@endsection
@section('content')
    @include('hr-dashboard.partials.urgent-tasks')
@endsection
