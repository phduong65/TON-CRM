@php($modalId = 'editDocTypeModal')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Sửa loại giấy tờ'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ old('_type_id') ? route('hr-document-types.update', (int) old('_type_id')) : '#' }}" class="space-y-4">
        @csrf @method('PUT')<input type="hidden" name="_modal" value="{{ $modalId }}"><input type="hidden" name="_type_id" id="{{ $modalId }}-id" value="{{ old('_type_id') }}">@include('hr.partials.errors', ['modalId' => $modalId])
        @include('hr-document-matrix.partials.type-fields', ['modalId' => $modalId])
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu thay đổi</button></footer>
@include('hr.partials.modal-end')
@push('scripts')
<script>
function openEditDocTypeModal(button) {
    const t = JSON.parse(button.dataset.type);
    const id = 'editDocTypeModal';
    const form = document.getElementById(id + '-form');
    form.action = button.dataset.action;
    document.getElementById(id + '-id').value = t.id;
    form.elements['code'].value = t.code;
    form.elements['name'].value = t.name;
    form.elements['description'].value = t.description || '';
    form.elements['branch_id'].value = t.branch_id || '';
    form.elements['sort_order'].value = t.sort_order;
    form.elements['applies_to[is_office]'].value = (t.is_office === null || t.is_office === undefined) ? '' : (t.is_office ? '1' : '0');
    form.querySelectorAll('input[name="applies_to[employment_types][]"]').forEach(function (c) { c.checked = t.employment_types.indexOf(c.value) !== -1; });
    Array.from(form.elements['applies_to[position_ids][]'].options).forEach(function (o) { o.selected = t.position_ids.indexOf(parseInt(o.value, 10)) !== -1; });
    document.getElementById(id + '-required').checked = !!t.is_required;
    document.getElementById(id + '-expiry').checked = !!t.has_expiry;
    document.getElementById(id + '-active').checked = !!t.is_active;
    openModal(id);
}
</script>
@endpush
