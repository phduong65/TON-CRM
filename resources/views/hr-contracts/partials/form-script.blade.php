@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-contract-form]').forEach(function (form) {
        const rows = form.querySelector('[data-allowances]');
        const employee = form.querySelector('[data-contract-employee]');
        const type = form.querySelector('[data-contract-type]');
        const templates = form.querySelector('[data-contract-template]');
        const uploads = form.querySelector('[data-form-uploads]');
        const uploadInput = uploads.querySelector('[data-form-files]');
        const dropzone = uploads.querySelector('[data-form-dropzone]');
        const fileList = uploads.querySelector('[data-form-file-list]');
        const uploadError = uploads.querySelector('[data-form-upload-error]');
        let previewUrls = [], previewGeneration = 0;
        const allowedFiles = ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'xls', 'xlsx'];
        function refreshFiles() {
            const generation = ++previewGeneration;
            previewUrls.forEach(url => URL.revokeObjectURL(url));
            previewUrls = [];
            fileList.replaceChildren();
            uploadError.classList.add('hidden');
            const files = Array.from(uploadInput.files);
            if (files.length > 10 || files.reduce((sum, file) => sum + file.size, 0) > 50 * 1024 * 1024 || files.some(file => !allowedFiles.includes(file.name.split('.').pop().toLowerCase()) || !file.size || file.size > 10 * 1024 * 1024)) {
                uploadInput.value = '';
                uploadError.textContent = 'Chọn tối đa 10 tệp PDF, JPG, PNG, DOCX hoặc Excel; mỗi tệp tối đa 10 MB và tổng tối đa 50 MB.';
                uploadError.classList.remove('hidden');
                return;
            }
            files.forEach(async function (file, index) {
                const ext = file.name.split('.').pop().toLowerCase();
                const isImage = ['jpg', 'jpeg', 'png'].includes(ext);
                const original = URL.createObjectURL(file);
                previewUrls.push(original);
                const card = document.createElement('article');
                card.className = 'min-w-0 overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800';
                card.innerHTML = '<div data-thumb class="flex h-28 items-center justify-center overflow-hidden bg-slate-100 dark:bg-slate-900"></div><div class="p-3"><div class="flex items-start justify-between gap-2"><p data-name class="min-w-0 break-all text-xs font-semibold"></p><span class="shrink-0 rounded-md bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">Nháp</span></div><p data-status class="mt-1 text-xs text-slate-500" aria-live="polite"></p><div class="mt-3 flex flex-wrap gap-2"><button type="button" data-view class="btn-primary btn-sm" disabled><i class="bi bi-eye" aria-hidden="true"></i> Xem</button><a data-download class="btn-secondary btn-sm"><i class="bi bi-download" aria-hidden="true"></i> Tải về</a><button type="button" data-remove class="btn-secondary btn-sm"><i class="bi bi-x-lg" aria-hidden="true"></i> Bỏ chọn</button></div></div>';
                card.querySelector('[data-name]').textContent = file.name;
                const status = card.querySelector('[data-status]');
                status.textContent = (file.size / 1024 / 1024).toFixed(2) + ' MB · Chưa lưu';
                const download = card.querySelector('[data-download]');
                download.href = original; download.download = file.name;
                card.querySelector('[data-remove]').addEventListener('click', function () {
                    const selected = new DataTransfer();
                    Array.from(uploadInput.files).forEach((item, i) => { if (i !== index) selected.items.add(item); });
                    uploadInput.files = selected.files;
                    refreshFiles();
                });
                const thumb = card.querySelector('[data-thumb]');
                if (isImage) {
                    const image = document.createElement('img'); image.src = original; image.alt = 'Ảnh xem trước ' + file.name; image.className = 'h-full w-full object-contain'; thumb.append(image);
                } else {
                    const icon = document.createElement('div');
                    const colors = ext === 'pdf' ? 'text-red-700' : (ext === 'docx' ? 'text-blue-700' : 'text-emerald-700');
                    icon.className = 'flex h-16 w-14 flex-col items-center justify-center rounded-lg bg-white shadow-sm ' + colors;
                    const symbol = document.createElement('i'); symbol.className = 'bi ' + (ext === 'pdf' ? 'bi-file-earmark-pdf' : ext === 'docx' ? 'bi-file-earmark-word' : 'bi-file-earmark-excel') + ' text-xl'; symbol.setAttribute('aria-hidden', 'true');
                    const label = document.createElement('span'); label.className = 'mt-1 text-[10px] font-bold uppercase'; label.textContent = ext;
                    icon.append(symbol, label); thumb.append(icon);
                }
                fileList.append(card);
                const view = card.querySelector('[data-view]');
                try {
                    let url = original;
                    if (['docx', 'xlsx', 'xls'].includes(ext)) {
                        status.textContent = 'Đang chuẩn bị xem trước…';
                        const body = new FormData(); body.append('files[]', file);
                        const response = await fetch(uploads.dataset.previewUrl, {method: 'POST', headers: {'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json'}, body});
                        if (!response.ok) throw new Error('Không thể xem trước; có thể tải tệp về để mở.');
                        const blob = await response.blob();
                        if (generation !== previewGeneration) return;
                        url = URL.createObjectURL(blob); previewUrls.push(url);
                    } else if (ext === 'pdf') {
                        url = URL.createObjectURL(new Blob([file], {type: 'application/pdf'})); previewUrls.push(url);
                    }
                    if (generation !== previewGeneration) return;
                    view.dataset.previewKind = isImage ? 'image' : (ext === 'pdf' ? 'pdf' : 'document');
                    view.dataset.previewUrl = url; view.dataset.downloadUrl = original; view.dataset.fileName = file.name;
                    view.addEventListener('click', () => openContractPreview(view));
                    view.disabled = false;
                    status.textContent = (file.size / 1024 / 1024).toFixed(2) + ' MB · Chưa lưu';
                } catch (error) { if (generation === previewGeneration) status.textContent = error.message; }
            });
        }
        uploadInput.addEventListener('change', refreshFiles);
        ['dragenter', 'dragover'].forEach(name => dropzone.addEventListener(name, event => { event.preventDefault(); dropzone.classList.add('ring-2', 'ring-pcrm-500'); }));
        ['dragleave', 'drop'].forEach(name => dropzone.addEventListener(name, event => { event.preventDefault(); dropzone.classList.remove('ring-2', 'ring-pcrm-500'); }));
        dropzone.addEventListener('drop', event => { if (event.dataTransfer.files.length) { uploadInput.files = event.dataTransfer.files; refreshFiles(); } });
        const money = new Intl.NumberFormat('vi-VN');
        const readMoney = value => Number(/^\d{1,3}(\.\d{3})+$/.test(value) ? value.replaceAll('.', '') : value) || 0;
        let nextIndex = Math.max(-1, ...Array.from(rows.querySelectorAll('[data-allowance-amount]')).map(el => Number(el.name.match(/\[(\d+)\]/)[1]))) + 1;
        function updateSummary() {
            const base = readMoney(form.elements.base_salary.value);
            const performance = readMoney(form.elements.performance_salary.value);
            let monthly = 0, insured = 0;
            const daily = [];
            rows.querySelectorAll('[data-allowance-row]').forEach(function (row) {
                const amount = readMoney(row.querySelector('[data-allowance-amount]').value);
                const workday = row.querySelector('[data-allowance-unit]').value === 'workday';
                const insurance = row.querySelector('[data-allowance-insured]');
                insurance.disabled = workday;
                row.querySelector('[data-allowance-label]').textContent = row.querySelector('input[name$="[name]"]').value || 'Phụ cấp mới';
                row.querySelector('[data-allowance-unit-label]').textContent = workday ? 'đ/ngày' : 'đ/tháng';
                row.querySelector('[data-allowance-note]').textContent = (row.querySelector('input[type="checkbox"][name$="[prorated]"]').checked ? 'Theo ngày công' : 'Cố định') + (insurance.checked && !workday ? ' · đóng BHXH' : ' · không đóng BHXH');
                if (workday) {
                    insurance.checked = false;
                    if (amount) daily.push(row.querySelector('input[name$="[name]"]').value + ': ' + money.format(amount) + ' đ/ngày làm việc');
                } else {
                    monthly += amount;
                    if (insurance.checked) insured += amount;
                }
            });
            form.querySelector('[data-contract-summary]').textContent = 'Tổng thỏa thuận theo tháng: ' + money.format(base + performance + monthly) + ' đồng = lương hợp đồng ' + money.format(base) + ' + phụ cấp theo tháng ' + money.format(monthly) + ' + lương hiệu suất mục tiêu ' + money.format(performance) + '. Lương tính BHXH theo các khoản đã chọn: ' + money.format(base + insured) + ' đồng.' + (daily.length ? ' Tính riêng theo ngày công: ' + daily.join('; ') + '.' : '') + ' Các khoản theo ngày công sẽ được quyết toán theo công thực tế.';
        }
        function updateTemplates() {
            const person = employee.selectedOptions[0];
            let best = null, bestScore = -1;
            Array.from(templates.options).slice(1).forEach(function (option) {
                const has = (key, value) => { const list = JSON.parse(option.dataset[key] || '[]').map(String); return !list.length || list.includes(String(value)); };
                const match = person && person.value && has('types', type.value) && has('teams', person.dataset.team) && has('positions', person.dataset.position) && (!option.dataset.branch || option.dataset.branch === person.dataset.branch) && (option.dataset.group === 'all' || option.dataset.group === person.dataset.group);
                option.hidden = !match;
                option.disabled = !match;
                const score = (option.dataset.branch ? 8 : 0) + (JSON.parse(option.dataset.positions).length ? 4 : 0) + (JSON.parse(option.dataset.teams).length ? 2 : 0) + (option.dataset.group !== 'all' ? 1 : 0);
                if (match && score > bestScore) { best = option; bestScore = score; }
            });
            if (templates.selectedOptions[0]?.disabled) templates.value = '';
            form.querySelector('[data-template-hint]').textContent = templates.value ? 'Đang dùng mẫu đã chọn.' : (best ? 'Tự chọn: ' + best.textContent : 'Chưa có mẫu phù hợp; văn bản dùng thông tin tóm tắt hợp đồng.');
        }
        form.querySelector('[data-add-allowance]').addEventListener('click', function () {
            if (rows.children.length >= 30) return;
            const html = form.querySelector('[data-allowance-template]').innerHTML.replaceAll('__INDEX__', String(nextIndex++));
            rows.insertAdjacentHTML('beforeend', html);
            rows.lastElementChild.querySelector('details').open = true;
            updateSummary();
        });
        rows.addEventListener('click', function (event) { const button = event.target.closest('[data-remove-allowance]'); if (button) { button.closest('[data-allowance-row]').remove(); updateSummary(); } });
        form.addEventListener('input', updateSummary);
        form.addEventListener('change', updateSummary);
        form.addEventListener('focusout', function (event) { if (event.target.matches('[data-contract-money]') && /^\d+(\.\d+)*$/.test(event.target.value)) event.target.value = money.format(readMoney(event.target.value)); });
        const branchFilter = form.querySelector('[data-contract-branch-filter]');
        const employeeSearch = form.querySelector('[data-contract-employee-search]');
        const employeePlaceholder = employee.options[0];
        const employeeOptions = Array.from(employee.options).slice(1);
        const plain = (text) => text.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd').toLowerCase();
        function filterEmployees() {
            const query = plain(employeeSearch.value.trim());
            const branch = branchFilter.value;
            const current = employee.value;
            const shown = employeeOptions.filter(function (option) {
                return option.value === current || ((!branch || option.dataset.branch === branch) && (!query || plain(option.textContent).includes(query)));
            });
            employeePlaceholder.textContent = (query || branch) ? 'Chọn nhân viên (' + shown.filter(o => o.value !== current).length + ' kết quả)' : 'Chọn nhân viên';
            employee.replaceChildren(employeePlaceholder, ...shown);
            employee.value = current;
        }
        employeeSearch.addEventListener('input', filterEmployees);
        branchFilter.addEventListener('change', function () {
            const chosen = employee.selectedOptions[0];
            if (chosen && chosen.value && branchFilter.value && chosen.dataset.branch !== branchFilter.value) {
                employee.value = '';
                employee.dispatchEvent(new Event('change'));
            }
            filterEmployees();
        });
        employee.addEventListener('change', function () {
            const option = employee.selectedOptions[0];
            form.elements.position_title.value = option?.dataset.title || '';
            form.elements.department.value = option?.dataset.department || '';
            updateTemplates();
        });
        type.addEventListener('change', updateTemplates);
        templates.addEventListener('change', updateTemplates);
        if (!form.elements.position_title.value) form.elements.position_title.value = employee.selectedOptions[0]?.dataset.title || '';
        if (!form.elements.department.value) form.elements.department.value = employee.selectedOptions[0]?.dataset.department || '';
        updateSummary();
        updateTemplates();
    });
    const editId = @json((int)request('edit'));
    if (editId && document.getElementById('contract-' + editId)) openModal('contract-' + editId);
});
</script>
@endpush
