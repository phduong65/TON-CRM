@php($modalId = 'delete-staffing-line')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Bỏ nhân viên khỏi cơ cấu'])
<form id="{{ $modalId }}-form" method="POST" action="#" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf @method('DELETE')
    <p class="text-sm">Bỏ <strong id="{{ $modalId }}-name"></strong> khỏi cơ cấu tháng này? Nhân viên và hợp đồng gốc không bị ảnh hưởng. Đồng bộ lại có thể đưa người này trở lại nếu họ vẫn thuộc cơ cấu theo hợp đồng.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-danger" type="submit" form="{{ $modalId }}-form">Bỏ khỏi cơ cấu</button></footer>
@include('hr.partials.modal-end')
