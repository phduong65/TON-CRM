@php($modalId = 'void-payout')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Huỷ bảng chi'])
<form id="{{ $modalId }}-form" method="POST" action="{{ route('payouts.void', $batch) }}" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
    <p class="text-sm">Huỷ bảng chi <strong>{{ $batch->code }}</strong>. Các dòng lương được nhả để lập lại bảng chi khác. Việc này được ghi vào nhật ký.</p>
    @if($batch->status === 'exported')
    <div class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200" role="alert">
        <p><strong>Cảnh báo:</strong> bảng chi này đã xuất file ngân hàng. Nếu ngân hàng đã xử lý file, huỷ rồi lập lại có thể dẫn đến chi trùng lương.</p>
        <label class="mt-2 flex items-start gap-2"><input type="checkbox" name="confirm_not_processed" value="1" required @checked(old('_modal') === $modalId && old('confirm_not_processed'))> <span>Tôi xác nhận ngân hàng chưa xử lý file này.</span></label>
    </div>
    @endif
    <div><label class="form-label" for="{{ $modalId }}-reason">Lý do huỷ</label>
        <textarea class="form-input" id="{{ $modalId }}-reason" name="reason" rows="3" maxlength="500" required>{{ old('_modal') === $modalId ? old('reason') : '' }}</textarea></div>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Đóng</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Huỷ bảng chi</button></footer>
@include('hr.partials.modal-end')
