@php($modalId = 'deleteRecurringModal')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Xoá việc định kỳ'])
<form id="{{ $modalId }}-form" method="POST" action="#" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf @method('DELETE')
    <p class="text-sm">Xoá việc định kỳ <strong id="{{ $modalId }}-name"></strong>? Việc sẽ không còn được nhắc hằng tháng.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-danger" type="submit" form="{{ $modalId }}-form">Xoá</button></footer>
@include('hr.partials.modal-end')
@push('scripts')
<script>
function openDeleteRecurringModal(action, name) {
    document.getElementById('deleteRecurringModal-form').action = action;
    document.getElementById('deleteRecurringModal-name').textContent = name;
    openModal('deleteRecurringModal');
}
</script>
@endpush
