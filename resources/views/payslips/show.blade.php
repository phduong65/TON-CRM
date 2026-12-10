@extends('layouts.admin')

@section('title', 'Phiếu lương '.$period->periodLabel())
@section('page-title', 'Phiếu lương '.$period->periodLabel())
@section('page-subtitle', ($payslip->employee?->name ?? '').' · phiên bản '.$payslip->version.($payslip->isRevoked() ? ' · đã thu hồi' : ''))
@section('breadcrumb', 'Nhân sự / Phiếu lương')

@section('page-actions')
<a class="btn-secondary" href="{{ route('payroll.show', ['period' => $period, 'tab' => 'payslips']) }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Danh sách</a>
@endsection

@section('content')
<div class="grid gap-4 lg:grid-cols-2">
    @include('payslips.partials.payslip-card')
    <div>
        <h2 class="mb-2 text-sm font-semibold">Câu hỏi của nhân viên</h2>
        <div class="space-y-3">
            @forelse($payslip->questions as $q)
            <div class="card p-3 text-sm">
                <p class="text-xs text-slate-500">{{ $q->created_at->format('d/m/Y H:i') }}</p><p>{{ $q->body }}</p>
                @if($q->answer)<p class="mt-2 rounded bg-slate-50 p-2 dark:bg-slate-900"><span class="text-xs text-slate-500">{{ $q->answerer?->name }} trả lời:</span><br>{{ $q->answer }}</p>
                @elseif($canAnswer)@include('payslips.partials.answer-modal')@endif
            </div>
            @empty
            <p class="text-sm text-slate-500">Chưa có câu hỏi.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
