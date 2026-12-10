@php($modalId = 'editRecurringModal')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Sửa việc định kỳ'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="#" class="space-y-4">
        @csrf @method('PUT')<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
        @include('hr-inbox.partials.recurring-fields', ['modalId' => $modalId])
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu thay đổi</button></footer>
@include('hr.partials.modal-end')
@push('scripts')
<script>
function openEditRecurringModal(btn) {
    const d = JSON.parse(btn.dataset.recurring), p = 'editRecurringModal-';
    document.getElementById(p + 'form').action = btn.dataset.action;
    document.getElementById(p + 'name').value = d.name;
    document.getElementById(p + 'day').value = d.day_of_month;
    document.getElementById(p + 'remind').value = d.remind_before_days;
    document.getElementById(p + 'branch').value = d.branch_id || '';
    document.getElementById(p + 'owner').value = d.owner_user_id || '';
    document.getElementById(p + 'route').value = d.target_route || '';
    document.getElementById(p + 'weekend').checked = !!d.shift_weekend;
    document.getElementById(p + 'active').checked = !!d.is_active;
    openModal('editRecurringModal');
}
</script>
@endpush
