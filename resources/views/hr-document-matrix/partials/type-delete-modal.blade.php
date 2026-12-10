@php($modalId = 'deleteDocTypeModal')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Xoá loại giấy tờ'])
<form id="{{ $modalId }}-form" method="POST" action="#" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf @method('DELETE')
    <p class="text-sm">Xoá loại giấy tờ <strong id="{{ $modalId }}-name"></strong>? Loại này sẽ biến mất khỏi ma trận; các tệp đã tải lên vẫn được giữ.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-danger" type="submit" form="{{ $modalId }}-form">Xoá</button></footer>
@include('hr.partials.modal-end')
@push('scripts')
<script>
function openDeleteDocTypeModal(action, name) {
    document.getElementById('deleteDocTypeModal-form').action = action;
    document.getElementById('deleteDocTypeModal-name').textContent = name;
    openModal('deleteDocTypeModal');
}
</script>
@endpush
