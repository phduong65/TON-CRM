<div id="contractPreviewViewer" data-pcrm-modal="ready" style="--pcrm-modal-z: 1100" class="fixed inset-0 hidden flex-col bg-slate-950/95 text-white" role="dialog" aria-modal="true" aria-labelledby="contractPreviewTitle">
    <div class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-b border-white/10 px-4 py-3 sm:px-6">
        <div class="min-w-0"><p class="text-xs font-medium text-slate-400">Xem bản ký</p><h2 id="contractPreviewTitle" class="mt-1 max-w-xl truncate text-sm font-semibold text-white"></h2></div>
        <div class="flex flex-wrap items-center gap-2"><x-doc.zoom id="contractPreviewZoom" class="contract-preview-zoom rounded-full border border-white/20 px-1 py-0.5" /><a id="contractPreviewOpen" class="rounded-lg border border-white/20 px-3 py-2 text-xs font-semibold text-white hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-white" target="_blank" rel="noopener noreferrer">Mở tab mới</a><a id="contractPreviewDownload" class="rounded-lg border border-white/20 px-3 py-2 text-xs font-semibold text-white hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-white">Tải xuống</a><button type="button" class="rounded-lg bg-white px-3 py-2 text-xs font-semibold text-slate-900 hover:bg-slate-200 focus-visible:outline-2 focus-visible:outline-white" onclick="closeContractPreview()">Đóng</button></div>
    </div>
    <div id="contractPreviewStage" class="min-h-0 flex-1 overflow-auto p-4 sm:p-6"><img id="contractPreviewImage" class="mx-auto hidden h-auto max-w-none rounded" alt="Bản ký hợp đồng"><iframe id="contractPreviewFrame" class="mx-auto hidden h-full w-full max-w-6xl rounded-lg bg-white" title="Xem trước bản ký" sandbox="allow-same-origin"></iframe></div>
</div>
@push('scripts')
<script>
const contractPreviewZoom = { kind: 'image', url: '', zoom: 1, fit: true, timer: null };
function contractPreviewParts() {
    const viewer = document.getElementById('contractPreviewViewer');
    return { viewer, stage: document.getElementById('contractPreviewStage'), image: document.getElementById('contractPreviewImage'), frame: document.getElementById('contractPreviewFrame'), label: viewer.querySelector('[data-doczoom-label]') };
}
function applyContractPreviewZoom(immediate) {
    const state = contractPreviewZoom, p = contractPreviewParts();
    if (state.kind === 'image') {
        if (!p.image.naturalWidth) return;
        if (state.fit) state.zoom = Math.min(4, Math.max(0.1, Math.floor((p.stage.clientWidth - 32) / p.image.naturalWidth * 20) / 20)) || 1;
        p.image.style.width = Math.round(p.image.naturalWidth * state.zoom) + 'px';
    } else if (state.kind === 'pdf') {
        /* Trình xem PDF của trình duyệt đọc tham số fragment; đặt lại src để áp mức mới (Safari có thể bỏ qua). */
        const load = function () {
            p.frame.removeAttribute('src');
            p.frame.src = state.url + '#' + (state.fit ? 'zoom=page-width' : 'zoom=' + Math.round(state.zoom * 100)) + '&toolbar=0';
        };
        window.clearTimeout(state.timer);
        if (immediate) load(); else state.timer = window.setTimeout(load, 200);
    } else {
        try { p.frame.contentDocument.documentElement.style.zoom = String(state.fit ? 1 : state.zoom); } catch (_) {}
    }
    if (p.label) p.label.textContent = state.kind === 'pdf' && state.fit ? 'Vừa' : Math.round(state.zoom * 100) + '%';
}
function setContractPreviewZoom(value, manual) {
    const state = contractPreviewZoom;
    state.zoom = Math.min(4, Math.max(0.25, Math.round(value * 100) / 100));
    if (manual) state.fit = false;
    applyContractPreviewZoom(false);
}
function resetContractPreviewZoom() {
    contractPreviewZoom.fit = true;
    contractPreviewZoom.zoom = 1;
    applyContractPreviewZoom(true);
}
document.getElementById('contractPreviewViewer').addEventListener('click', function (event) {
    const button = event.target.closest('[data-doczoom-act]');
    if (!button) return;
    const act = button.getAttribute('data-doczoom-act'), state = contractPreviewZoom;
    if (act === 'fit') { state.fit = true; applyContractPreviewZoom(true); return; }
    if (act === '100') { state.zoom = 1; state.fit = false; applyContractPreviewZoom(true); return; }
    setContractPreviewZoom(state.zoom + (act === 'in' ? 0.1 : -0.1), true);
});
document.getElementById('contractPreviewStage').addEventListener('wheel', function (event) {
    if (!event.ctrlKey) return;
    event.preventDefault();
    setContractPreviewZoom(contractPreviewZoom.zoom + (event.deltaY < 0 ? 0.05 : -0.05), true);
}, { passive: false });
document.getElementById('contractPreviewImage').addEventListener('load', function () { applyContractPreviewZoom(true); });
document.getElementById('contractPreviewFrame').addEventListener('load', function () {
    if (contractPreviewZoom.kind === 'document') applyContractPreviewZoom(true);
});
window.addEventListener('resize', function () {
    if (contractPreviewZoom.fit && contractPreviewZoom.kind === 'image' && !document.getElementById('contractPreviewViewer').classList.contains('hidden')) applyContractPreviewZoom(true);
});
function openContractPreview(button) {
    const p = contractPreviewParts(), viewer = p.viewer;
    document.getElementById('contractPreviewTitle').textContent = button.dataset.fileName;
    document.getElementById('contractPreviewOpen').href = button.dataset.previewUrl;
    const download = document.getElementById('contractPreviewDownload');
    download.href = button.dataset.downloadUrl;
    download.download = button.dataset.fileName;
    const kind = button.dataset.previewKind === 'image' ? 'image' : (button.dataset.previewKind === 'pdf' ? 'pdf' : 'document');
    const isImage = kind === 'image';
    if (kind === 'pdf') p.frame.removeAttribute('sandbox');
    else p.frame.setAttribute('sandbox', 'allow-same-origin');
    p.image.classList.toggle('hidden', !isImage);
    p.frame.classList.toggle('hidden', isImage);
    Object.assign(contractPreviewZoom, { kind: kind, url: button.dataset.previewUrl, zoom: 1, fit: true });
    p.image.style.width = '';
    if (p.label) p.label.textContent = kind === 'pdf' ? 'Vừa' : '100%';
    viewer.classList.remove('hidden');
    viewer.classList.add('flex');
    if (isImage) p.image.src = button.dataset.previewUrl;
    else if (kind === 'pdf') applyContractPreviewZoom(true);
    else p.frame.src = button.dataset.previewUrl;
    viewer.querySelector('button').focus();
    viewer._returnFocus = button;
}
function closeContractPreview() {
    const p = contractPreviewParts(), viewer = p.viewer;
    window.clearTimeout(contractPreviewZoom.timer);
    p.frame.removeAttribute('src');
    p.image.removeAttribute('src');
    p.image.style.width = '';
    contractPreviewZoom.fit = true;
    contractPreviewZoom.zoom = 1;
    viewer.classList.add('hidden');
    viewer.classList.remove('flex');
    viewer._returnFocus?.focus();
}
document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && !document.getElementById('contractPreviewViewer').classList.contains('hidden')) {
        event.stopImmediatePropagation();
        closeContractPreview();
    }
}, true);
function loadContractThumbnails(modal) {
    if (modal.classList.contains('hidden')) return;
    modal.querySelectorAll('[data-contract-thumbnail]').forEach(function (preview) {
        if (!preview.hasAttribute('src')) preview.src = preview.dataset.contractThumbnail;
    });
}
document.querySelectorAll('[id^="contract-files-"][role="dialog"]').forEach(function (modal) {
    loadContractThumbnails(modal);
    new MutationObserver(function () { loadContractThumbnails(modal); }).observe(modal, { attributes: true, attributeFilter: ['class'] });
});
document.querySelectorAll('[data-contract-dropzone]').forEach(function (zone) {
    const input = zone.querySelector('input[type="file"]');
    const modal = zone.closest('[role="dialog"]');
    const section = modal.querySelector('[data-contract-drafts]');
    const list = section.querySelector('[data-draft-list]');
    let urls = [];
    let generation = 0;
    let uploading = false;
    const progressBox = zone.querySelector('[data-upload-progress]');
    const progress = progressBox.querySelector('progress');
    const progressMessage = progressBox.querySelector('[data-upload-message]');
    const progressPercent = progressBox.querySelector('[data-upload-percent]');
    const errorBox = zone.querySelector('[data-upload-error]');
    const saveButton = modal.querySelector('button[form="' + zone.id + '"]');
    zone.addEventListener('submit', function (event) {
        event.preventDefault();
        if (uploading) return;
        errorBox.classList.add('hidden');
        const selected = Array.from(input.files);
        const invalid = selected.find(file => !['pdf', 'jpg', 'jpeg', 'png', 'docx', 'xlsx', 'xls'].includes(file.name.split('.').pop().toLowerCase()) || file.size > 10 * 1024 * 1024 || file.size === 0);
        if (!selected.length || selected.length > 10 || invalid || selected.reduce((sum, file) => sum + file.size, 0) > 50 * 1024 * 1024) {
            errorBox.textContent = 'Chọn tối đa 10 tệp hợp lệ, mỗi tệp tối đa 10 MB và tổng tối đa 50 MB.';
            errorBox.classList.remove('hidden');
            return;
        }
        const payload = new FormData(zone);
        const xhr = new XMLHttpRequest();
        uploading = true;
        saveButton.disabled = true;
        input.disabled = true;
        list.querySelectorAll('button').forEach(button => { button.disabled = true; });
        progressBox.classList.remove('hidden');
        progress.value = 0;
        progressPercent.textContent = '0%';
        progressMessage.textContent = 'Đang tải các tệp lên';
        xhr.open('POST', zone.action);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-CSRF-TOKEN', document.querySelector('meta[name="csrf-token"]').content);
        xhr.upload.addEventListener('progress', function (event) {
            if (!event.lengthComputable) return;
            const percent = Math.min(99, Math.round(event.loaded * 100 / event.total));
            progress.value = percent;
            progressPercent.textContent = percent + '%';
            if (event.loaded >= event.total) progressMessage.textContent = 'Đang kiểm tra và lưu tệp';
        });
        function finishWithError(message) {
            uploading = false;
            saveButton.disabled = false;
            input.disabled = false;
            list.querySelectorAll('button').forEach(button => { button.disabled = button.hasAttribute('data-view') && !button.dataset.previewUrl; });
            progressBox.classList.add('hidden');
            errorBox.textContent = message;
            errorBox.classList.remove('hidden');
        }
        xhr.addEventListener('load', function () {
            let result = {};
            try { result = JSON.parse(xhr.responseText); } catch (_) {}
            if (xhr.status >= 200 && xhr.status < 300 && result.redirect) {
                progress.value = 100;
                progressPercent.textContent = '100%';
                progressMessage.textContent = 'Đã lưu bản ký';
                window.setTimeout(function () { window.location.assign(result.redirect); }, 500);
                return;
            }
            const messages = result.errors ? Object.values(result.errors).flat().join(' ') : '';
            finishWithError(messages || (xhr.status === 413 ? 'Tệp vượt quá giới hạn tải lên của máy chủ.' : result.message || 'Không thể tải tệp lên. Vui lòng thử lại.'));
        });
        xhr.addEventListener('error', function () { finishWithError('Mất kết nối khi tải tệp lên. Vui lòng thử lại.'); });
        xhr.addEventListener('abort', function () { finishWithError('Quá trình tải tệp lên đã bị hủy.'); });
        xhr.send(payload);
    });
    input.addEventListener('change', function () {
        const current = ++generation;
        urls.forEach(url => URL.revokeObjectURL(url));
        urls = [];
        list.replaceChildren();
        const label = zone.querySelector('[data-file-selection]');
        label.textContent = input.files.length ? Array.from(input.files).map(file => file.name).join(', ') : 'Chưa chọn tệp';
        section.classList.toggle('hidden', !input.files.length);
        section.classList.toggle('contents', !!input.files.length);
        Array.from(input.files).forEach(async function (file, index) {
            const extension = file.name.split('.').pop().toLowerCase();
            const image = ['jpg', 'jpeg', 'png'].includes(extension);
            const office = ['docx', 'xlsx', 'xls'].includes(extension);
            const card = document.createElement('article');
            card.className = 'overflow-hidden rounded-xl border border-pcrm-200 bg-white dark:border-slate-600 dark:bg-slate-900';
            card.innerHTML = '<div data-preview class="flex h-44 items-center justify-center overflow-hidden bg-pcrm-50 text-xs text-slate-500 dark:bg-slate-800">Đang chuẩn bị xem trước…</div><div class="space-y-2 p-3"><div class="flex items-start justify-between gap-2"><p data-name class="min-w-0 break-all text-sm font-semibold text-slate-900 dark:text-white"></p><span class="shrink-0 rounded-md bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">Nháp</span></div><p data-status class="text-xs text-slate-500" aria-live="polite">Chưa lưu</p><div class="flex flex-wrap gap-2"><button type="button" data-view class="btn-primary btn-sm" disabled><i class="bi bi-eye" aria-hidden="true"></i><span>Xem</span></button><a data-download class="btn-secondary btn-sm"><i class="bi bi-download" aria-hidden="true"></i><span>Tải về</span></a><button type="button" data-remove class="btn-secondary btn-sm"><i class="bi bi-x-lg" aria-hidden="true"></i><span>Bỏ chọn</span></button></div></div>';
            card.querySelector('[data-name]').textContent = file.name;
            const view = card.querySelector('[data-view]');
            const placeholder = card.querySelector('[data-preview]');
            const status = card.querySelector('[data-status]');
            const originalUrl = URL.createObjectURL(file);
            urls.push(originalUrl);
            const download = card.querySelector('[data-download]');
            download.href = originalUrl;
            download.download = file.name;
            download.setAttribute('aria-label', 'Tải tệp gốc ' + file.name);
            card.querySelector('[data-remove]').addEventListener('click', function () {
                const selected = new DataTransfer();
                Array.from(input.files).forEach((item, i) => { if (i !== index) selected.items.add(item); });
                input.files = selected.files;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
            list.append(card);
            try {
                if (!['pdf', 'jpg', 'jpeg', 'png', 'docx', 'xlsx', 'xls'].includes(extension) || file.size > 10 * 1024 * 1024) throw new Error('Tệp không đúng định dạng hoặc quá 10 MB.');
                let previewUrl = originalUrl;
                if (extension === 'pdf') {
                    previewUrl = URL.createObjectURL(new Blob([file], { type: 'application/pdf' }));
                    urls.push(previewUrl);
                }
                if (office) {
                    const payload = new FormData();
                    payload.append('files[]', file);
                    const response = await fetch(zone.dataset.previewUpload, { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json' }, body: payload });
                    if (!response.ok) throw new Error('Không thể xem trước tệp. Hãy kiểm tra tệp và thử lại.');
                    const blob = await response.blob();
                    if (current !== generation) return;
                    previewUrl = URL.createObjectURL(blob);
                    urls.push(previewUrl);
                }
                if (current !== generation) return;
                if (image) {
                    const preview = document.createElement('img');
                    preview.className = 'h-full w-full object-contain';
                    preview.alt = 'Xem trước ' + file.name;
                    preview.src = previewUrl;
                    placeholder.replaceChildren(preview);
                } else {
                    const icon = document.createElement('div');
                    const fileStyles = {
                        pdf: ['text-red-700 dark:text-red-300', 'bi-file-earmark-text'],
                        xlsx: ['text-emerald-700 dark:text-emerald-300', 'bi-file-earmark-excel'],
                        xls: ['text-emerald-700 dark:text-emerald-300', 'bi-file-earmark-excel'],
                        docx: ['text-blue-700 dark:text-blue-300', 'bi-file-earmark-text']
                    };
                    const style = fileStyles[extension] || ['text-slate-600 dark:text-slate-300', 'bi-file-earmark-text'];
                    icon.className = 'flex h-16 w-14 flex-col items-center justify-center rounded-lg border border-slate-200 bg-white shadow-sm dark:border-slate-600 dark:bg-slate-900 ' + style[0];
                    const symbol = document.createElement('i');
                    symbol.className = 'bi ' + style[1] + ' text-xl';
                    symbol.setAttribute('aria-hidden', 'true');
                    const type = document.createElement('span');
                    type.className = 'mt-1 text-[10px] font-bold uppercase';
                    type.textContent = extension;
                    icon.append(symbol, type);
                    placeholder.replaceChildren(icon);
                }
                view.dataset.previewKind = image ? 'image' : (extension === 'pdf' ? 'pdf' : 'document');
                view.dataset.previewUrl = previewUrl;
                view.dataset.downloadUrl = originalUrl;
                view.dataset.fileName = file.name;
                view.addEventListener('click', function () { openContractPreview(view); });
                view.disabled = false;
            } catch (error) {
                if (current === generation) { placeholder.textContent = 'Không có bản xem trước'; status.textContent = error.message; }
            }
        });
    });
    ['dragenter', 'dragover'].forEach(function (name) {
        zone.addEventListener(name, function (event) { event.preventDefault(); zone.classList.add('ring-2', 'ring-pcrm-500'); });
    });
    ['dragleave', 'drop'].forEach(function (name) {
        zone.addEventListener(name, function (event) { event.preventDefault(); zone.classList.remove('ring-2', 'ring-pcrm-500'); });
    });
    zone.addEventListener('drop', function (event) {
        if (!uploading && event.dataTransfer.files.length) { const input = zone.querySelector('input[type="file"]'); input.files = event.dataTransfer.files; input.dispatchEvent(new Event('change', { bubbles: true })); }
    });
});
</script>
@endpush
