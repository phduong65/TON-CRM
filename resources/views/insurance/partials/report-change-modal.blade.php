@php($modalId = 'report-insurance-change')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Đánh dấu đã báo cơ quan BHXH'])
<form id="{{ $modalId }}-form" method="POST" action="{{ old('_change_id') ? route('insurance.changes.report', (int) old('_change_id')) : '#' }}" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf<input type="hidden" name="_modal" value="{{ $modalId }}"><input type="hidden" name="_change_id" id="{{ $modalId }}-id" value="{{ old('_change_id') }}">@include('hr.partials.errors', ['modalId' => $modalId])
    <p class="text-sm" id="{{ $modalId }}-label"></p>
    <div><label class="form-label" for="{{ $modalId }}-ref">Số tham chiếu hồ sơ (nếu có)</label><input class="form-input" id="{{ $modalId }}-ref" name="reference_no" maxlength="100" value="{{ old('_modal') === $modalId ? old('reference_no') : '' }}" autocomplete="off"></div>
    <div><label class="form-label" for="{{ $modalId }}-note">Ghi chú</label><textarea class="form-input" id="{{ $modalId }}-note" name="note" rows="2" maxlength="500">{{ old('_modal') === $modalId ? old('note') : '' }}</textarea></div>
    <p class="text-xs text-slate-500">Đánh dấu một lần là đủ; bấm lại sẽ không đổi thời điểm đã báo đầu tiên.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Xác nhận đã báo</button></footer>
@include('hr.partials.modal-end')
@push('scripts')
<script>
window.openReportInsuranceChange = function (button) {
    document.getElementById('report-insurance-change-form').action = button.dataset.action;
    document.getElementById('report-insurance-change-id').value = button.dataset.id;
    document.getElementById('report-insurance-change-label').textContent = button.dataset.label;
    openModal('report-insurance-change');
};
</script>
@endpush
