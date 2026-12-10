@php($modalId = 'lock-payroll')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Chốt bảng lương'])
<form id="{{ $modalId }}-form" method="POST" action="{{ route('payroll.lock', $period) }}" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
    <p class="text-sm">Chốt bảng lương tháng <strong>{{ $period->periodLabel() }}</strong>. Sau khi chốt, mọi số liệu chỉ đọc; muốn sửa phải mở lại và nêu lý do.</p>
    <ul class="space-y-1 text-sm" data-lock-checklist>
        @foreach($readiness['checks'] ?? [] as $check)
        <li class="flex items-start gap-2"><i class="bi {{ $check['ok'] ? 'bi-check-circle-fill text-emerald-600' : 'bi-x-circle-fill text-red-600' }} mt-0.5" aria-hidden="true"></i>
            <span>{{ $check['label'] }}@if(! $check['ok'] && $check['detail'])<br><span class="text-xs text-red-600 dark:text-red-400">{{ $check['detail'] }}</span>@endif</span></li>
        @endforeach
    </ul>
    @if(! empty($readiness['unverified']))
    <div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
        <p class="font-semibold">Còn {{ count($readiness['unverified']) }} tham số chưa được xác nhận:</p>
        <ul class="mt-1 list-disc pl-5 text-xs">@foreach($readiness['unverified'] as $key => $row)<li>{{ config('payroll.parameters', [])[$key]['label'] ?? $key }}</li>@endforeach</ul>
        <label class="mt-2 flex items-start gap-2 text-sm"><input type="checkbox" name="acknowledge_unverified" value="1" class="mt-1"> <span>Tôi hiểu và chấp nhận chốt với tham số chưa xác nhận. Bảng lương sẽ không duyệt được cho đến khi quản trị viên xác nhận các tham số này.</span></label>
    </div>
    @endif
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Chốt bảng lương</button></footer>
@include('hr.partials.modal-end')
