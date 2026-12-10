@php($modalId = 'edit-c12')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Sửa số liệu mẫu C12'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ old('_record_id') ? route('insurance.c12.update', (int) old('_record_id')) : '#' }}" enctype="multipart/form-data" class="space-y-4">
        @csrf @method('PUT')<input type="hidden" name="_modal" value="{{ $modalId }}"><input type="hidden" name="_record_id" id="{{ $modalId }}-id" value="{{ old('_record_id') }}">@include('hr.partials.errors', ['modalId' => $modalId])
        <p class="rounded-lg bg-amber-50 p-3 text-xs text-amber-900 dark:bg-amber-950 dark:text-amber-100">Lịch sử sửa (số cũ và số mới) được ghi vào nhật ký hệ thống. Sau khi lưu, hệ thống đối soát lại.</p>
        @include('insurance.partials.c12-fields', ['modalId' => $modalId, 'mode' => 'edit'])
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu thay đổi</button></footer>
@include('hr.partials.modal-end')
@push('scripts')
<script>
window.openEditC12 = function (button) {
    const p = JSON.parse(button.dataset.c12);
    const id = 'edit-c12';
    document.getElementById(id + '-form').action = button.dataset.action;
    document.getElementById(id + '-id').value = p.id;
    document.getElementById(id + '-label').textContent = p.label;
    const set = function (suffix, value) { document.getElementById(id + '-' + suffix).value = value == null ? '' : value; };
    set('unit', p.unit_code); set('headcount', p.headcount); set('fund', p.insured_salary_fund); set('due', p.amount_due); set('paid', p.amount_paid);
    set('prior', p.prior_balance); set('late', p.late_interest); set('note', p.note);
    document.getElementById(id + '-file-name').textContent = p.file_name || '—';
    openModal(id);
};
</script>
@endpush
