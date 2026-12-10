@php($modalId = 'reopen-payroll')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Mở lại bảng lương'])
<form id="{{ $modalId }}-form" method="POST" action="{{ route('payroll.reopen', $period) }}" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
    <p class="text-sm">Mở lại bảng lương tháng <strong>{{ $period->periodLabel() }}</strong>. Các phiếu lương đã phát sẽ bị thu hồi và cần tính lại trước khi chốt. Việc này được ghi vào nhật ký.</p>
    @if(($payoutCounts['draft'] ?? 0) > 0)
    <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">Có <strong>{{ $payoutCounts['draft'] }}</strong> bảng chi lương nháp sẽ bị huỷ khi mở lại.</p>
    @endif
    @if((($payoutCounts['exported'] ?? 0) + ($payoutCounts['paid'] ?? 0)) > 0)
    <p class="rounded-lg bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200">Có {{ ($payoutCounts['exported'] ?? 0) + ($payoutCounts['paid'] ?? 0) }} bảng chi đã xuất file hoặc đã chi nên chưa thể mở lại; hãy huỷ bảng chi đã xuất (nếu ngân hàng chưa xử lý) trước.</p>
    @endif
    <div><label class="form-label" for="{{ $modalId }}-reason">Lý do mở lại</label>
        <textarea class="form-input" id="{{ $modalId }}-reason" name="reason" rows="3" maxlength="500" required>{{ old('_modal') === $modalId ? old('reason') : '' }}</textarea></div>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Mở lại</button></footer>
@include('hr.partials.modal-end')
