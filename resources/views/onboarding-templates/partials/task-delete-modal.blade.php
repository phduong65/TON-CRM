@php($modalId = 'task-delete')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Xoá việc khỏi mẫu'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="#">
        @csrf @method('DELETE')
        <p class="text-sm">Xoá việc <strong id="{{ $modalId }}-name"></strong> khỏi mẫu? Người đang hội nhập vẫn giữ việc này trong checklist của họ.</p>
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-danger" type="submit" form="{{ $modalId }}-form">Xoá việc</button></footer>
@include('hr.partials.modal-end')
