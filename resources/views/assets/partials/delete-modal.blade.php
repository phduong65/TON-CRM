@php($modalId = 'delete-asset')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Xoá tài sản'])
<form id="{{ $modalId }}-form" method="POST" action="#" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf @method('DELETE')
    <p class="text-sm">Xoá tài sản <strong id="{{ $modalId }}-name"></strong>? Tài sản biến khỏi danh sách; lịch sử bàn giao và mã tài sản vẫn được giữ lại.</p>
    <p class="text-xs text-slate-500">Không xoá được tài sản đang giao cho nhân viên. Hãy lập phiếu thu hồi trước.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-danger" type="submit" form="{{ $modalId }}-form">Xoá</button></footer>
@include('hr.partials.modal-end')
