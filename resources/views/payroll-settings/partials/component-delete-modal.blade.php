@php($modalId = 'delete-payroll-component')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Xoá khoản lương'])
<form id="{{ $modalId }}-form" method="POST" action="#" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf @method('DELETE')
    <p class="text-sm">Xoá khoản <strong id="{{ $modalId }}-name"></strong>? Các kỳ lương đã tính không bị ảnh hưởng.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-danger" type="submit" form="{{ $modalId }}-form">Xoá</button></footer>
@include('hr.partials.modal-end')
