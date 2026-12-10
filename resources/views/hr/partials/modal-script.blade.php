@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const oldModal = @json(old('_modal'));
    if (oldModal && document.getElementById(oldModal)) openModal(oldModal);
    document.querySelectorAll('[data-hr-audience]').forEach(function (select) {
        const form = select.closest('form');
        function updateFields() {
            form.querySelectorAll('[data-hr-target-fields]').forEach(function (group) {
                const active = group.dataset.hrTargetFields === select.value;
                group.classList.toggle('hidden', !active);
                group.querySelectorAll('select').forEach(function (field) { field.disabled = !active; });
            });
        }
        select.addEventListener('change', updateFields);
        updateFields();
    });
    document.querySelectorAll('[data-hr-preview-title]').forEach(function (field) {
        const form = field.closest('form');
        const preview = form.querySelector('[data-hr-preview]');
        if (!preview) return;
        function updatePreview() {
            preview.querySelector('[data-preview-title]').textContent = field.value || 'Tiêu đề thông báo';
            preview.querySelector('[data-preview-body]').textContent = form.querySelector('[name="body"]').value || 'Nội dung sẽ hiển thị tại đây.';
        }
        form.addEventListener('input', updatePreview);
        updatePreview();
    });
});
</script>
@endpush
