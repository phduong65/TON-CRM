@push('scripts')
<script>
document.addEventListener('click', function (event) {
    const button = event.target.closest('[data-contract-print]');
    if (!button) return;
    const modal = document.getElementById(button.dataset.contractPrint);
    const paper = modal?.querySelector('[data-contract-paper]');
    if (!paper) return;
    document.getElementById('contract-print-document')?.remove();
    const printable = document.createElement('div');
    printable.id = 'contract-print-document';
    printable.style.display = 'none';
    const copy = paper.cloneNode(true);
    copy.removeAttribute('contenteditable');
    copy.style.zoom = '';
    printable.appendChild(copy);
    document.body.appendChild(printable);
    document.body.classList.add('contract-document-print');
    window.print();
});
window.addEventListener('afterprint', function () {
    document.body.classList.remove('contract-document-print');
    document.getElementById('contract-print-document')?.remove();
});
</script>
@endpush
