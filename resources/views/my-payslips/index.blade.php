@extends('layouts.admin')

@section('title', 'Phiếu lương của tôi')
@section('page-title', 'Phiếu lương của tôi')
@section('page-subtitle', 'Các phiếu lương đã được phát cho bạn')
@section('breadcrumb', 'Phiếu lương của tôi')

@section('content')
<div class="space-y-2">
    @forelse($payslips as $s)
    <a href="{{ route('my-payslips.show', $s) }}" class="card flex items-center justify-between gap-3 p-4 hover:bg-slate-50 dark:hover:bg-slate-700">
        <div><p class="font-semibold">Phiếu lương tháng {{ $s->period?->periodLabel() }}</p>
            <p class="text-xs text-slate-500">Phát ngày {{ $s->published_at?->format('d/m/Y') }}@if($s->version > 1) · cập nhật lần {{ $s->version }}@endif</p></div>
        <i class="bi bi-chevron-right text-slate-400" aria-hidden="true"></i>
    </a>
    @empty
    <div class="card p-8 text-center text-slate-500">Bạn chưa có phiếu lương nào.</div>
    @endforelse
</div>
@endsection
