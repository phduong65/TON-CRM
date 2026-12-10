@php($modalId = 'edit-payroll-item')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Sửa số tiền một khoản'])
<form id="edit-payroll-item-form" method="POST" action="#" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf @method('PUT')<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
    <p class="text-sm font-medium" id="edit-payroll-item-title"></p>
    <div><label class="form-label" for="{{ $modalId }}-amount">Số tiền (đồng)</label><input class="form-input" type="number" min="0" step="1" id="{{ $modalId }}-amount" name="amount" required></div>
    <div><label class="form-label" for="{{ $modalId }}-note">Ghi chú</label><input class="form-input" type="text" maxlength="500" id="{{ $modalId }}-note" name="note"></div>
    <p class="text-xs text-slate-500">Việc sửa tay được ghi vào nhật ký. Khoản khấu trừ bắt buộc ghi chú lý do.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="edit-payroll-item-form">Lưu</button></footer>
@include('hr.partials.modal-end')
