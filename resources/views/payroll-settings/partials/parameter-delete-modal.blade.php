@php($modalId = 'delete-payroll-parameter')
@include('hr.partials.modal-start', ['modalTitle' => 'Xoá phiên bản tham số', 'modalId' => $modalId])
<form id="{{ $modalId }}-form" method="POST" action="#" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf @method('DELETE')
    <p class="text-sm">Xoá phiên bản <strong id="{{ $modalId }}-label"></strong> hiệu lực từ <strong id="{{ $modalId }}-from"></strong>? Phiên bản đã dùng cho kỳ lương đã chốt không xoá được.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-danger" type="submit" form="{{ $modalId }}-form">Xoá</button></footer>
@include('hr.partials.modal-end')
