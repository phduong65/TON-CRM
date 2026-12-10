@extends('layouts.admin')

@section('title', 'Phiếu lương '.$period->periodLabel())
@section('page-title', 'Phiếu lương '.$period->periodLabel())
@section('page-subtitle', 'Chỉ bạn xem được phiếu này')
@section('breadcrumb', 'Phiếu lương của tôi / '.$period->periodLabel())

@section('page-actions')
<a class="btn-secondary" href="{{ route('my-payslips.index') }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Danh sách</a>
<a class="btn-secondary" href="{{ route('my-payslips.print', $payslip) }}" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i> In</a>
@endsection

@section('content')
<div class="mx-auto max-w-xl space-y-4">
    @include('payslips.partials.payslip-card')

    <section class="card p-4 text-sm" aria-label="Câu hỏi về phiếu lương">
        <h2 class="mb-2 font-semibold">Câu hỏi về phiếu lương</h2>
        @foreach($payslip->questions as $q)
        <div class="mb-2 rounded bg-slate-50 p-2 dark:bg-slate-900"><p>{{ $q->body }}</p>@if($q->answer)<p class="mt-1 text-emerald-700 dark:text-emerald-300">Trả lời: {{ $q->answer }}</p>@else<p class="mt-1 text-xs text-slate-500">Đang chờ trả lời</p>@endif</div>
        @endforeach
        @if($payslip->canAsk())
        <button type="button" class="btn-secondary" onclick="openModal('ask-payslip-question')"><i class="bi bi-chat-dots" aria-hidden="true"></i> Hỏi về phiếu lương</button>
        <p class="mt-1 text-xs text-slate-500">Hạn gửi câu hỏi: {{ $payslip->question_deadline?->format('d/m/Y') }}</p>
        @else
        <p class="text-xs text-slate-500">Đã hết hạn gửi câu hỏi cho phiếu lương này.</p>
        @endif
    </section>
</div>
@if($payslip->canAsk())
@include('my-payslips.partials.question-modal')
@endif
@include('hr.partials.modal-script')
@endsection
