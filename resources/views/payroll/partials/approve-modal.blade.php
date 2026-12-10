@php($modalId = 'approve-payroll')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Duyệt bảng lương'])
<form id="{{ $modalId }}-form" method="POST" action="{{ route('payroll.approve', $period) }}" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf
    <p class="text-sm">Duyệt bảng lương tháng <strong>{{ $period->periodLabel() }}</strong> của <strong>{{ $period->branch?->name }}</strong> ({{ $totals['headcount'] ?? 0 }} nhân viên)?</p>
    @if(! empty($unverifiedUsed))
    <p class="rounded-lg bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200">Còn {{ count($unverifiedUsed) }} tham số chưa được xác nhận nên chưa duyệt được. Quản trị viên cần xác nhận tham số trước.</p>
    @endif
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Duyệt bảng lương</button></footer>
@include('hr.partials.modal-end')
