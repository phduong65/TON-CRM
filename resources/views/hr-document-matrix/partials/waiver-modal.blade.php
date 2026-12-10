@php($modalId = 'waiverDocModal')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Miễn giấy tờ · '.$employee->name])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ route('hr-document-waivers.store') }}" class="space-y-4">
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}"><input type="hidden" name="employee_id" value="{{ $employee->id }}">@include('hr.partials.errors', ['modalId' => $modalId])
        <div><label class="form-label" for="{{ $modalId }}-type">Loại giấy tờ</label>
            <select class="form-input" id="{{ $modalId }}-type" name="document_type_id" required>@foreach($waiverTypes as $t)<option value="{{ $t->id }}" @selected((string) old('document_type_id') === (string) $t->id)>{{ $t->name }}</option>@endforeach</select></div>
        <div><label class="form-label" for="{{ $modalId }}-reason">Lý do miễn</label><textarea class="form-input" id="{{ $modalId }}-reason" name="reason" rows="3" required maxlength="500">{{ old('_modal') === $modalId ? old('reason') : '' }}</textarea></div>
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Xác nhận miễn</button></footer>
@include('hr.partials.modal-end')
@push('scripts')
<script>
function openWaiverModal(typeId) {
    document.getElementById('waiverDocModal-type').value = String(typeId);
    openModal('waiverDocModal');
}
</script>
@endpush
