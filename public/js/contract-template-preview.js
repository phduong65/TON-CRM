/*
 * Modal "Xem trước mẫu hợp đồng": chọn công ty (theo chi nhánh), người mẫu (tìm kiếm) hoặc mẫu trống,
 * cảnh báo thiếu thông tin công ty, nút Sửa mẫu / Tải mẫu trống / Tải bản đang xem.
 * Phần thuần (kiểm thử Node): MODAL_ID, payload, missingText, canDownloadCurrent, currentDownloadUrl.
 * Dùng chung trạng thái người mẫu với trình soạn qua current().
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory(null);
    } else {
        root.ContractTemplatePreview = factory(root);
    }
})(typeof self !== 'undefined' ? self : this, function (win) {
    'use strict';

    var MODAL_ID = 'contract-template-preview';

    /** Body gửi POST contract-templates/preview. state: { html, templateId, branchId, mode: 'sample'|'blank', sample } */
    function payload(state) {
        var body = { html: state.html || '', template_id: state.templateId || null, branch_id: state.branchId ? Number(state.branchId) : null };
        if (state.mode === 'sample' && state.sample) {
            if (state.sample.contract_id) {
                body.contract_id = state.sample.contract_id;
            } else {
                body.employee_id = state.sample.employee_id;
            }
        } else {
            body.blank = true;
        }
        return body;
    }

    function missingText(fields) {
        return Array.isArray(fields) && fields.length ? 'Thiếu: ' + fields.join(', ') + '.' : '';
    }

    /** "Tải bản đang xem" dùng route GET cũ (mẫu đã lưu + hợp đồng của người mẫu): chỉ khi có hợp đồng và chi nhánh khớp. */
    function canDownloadCurrent(template, sample, mode) {
        if (mode !== 'sample' || !sample || !sample.contract_id || !template) {
            return false;
        }
        return template.branch_id == null || Number(template.branch_id) === Number(sample.branch_id);
    }

    function currentDownloadUrl(base, templateId, contractId) {
        var url = String(base || '').replace('__ID__', encodeURIComponent(String(templateId)));
        return url + (url.indexOf('?') === -1 ? '?' : '&') + 'contract_id=' + encodeURIComponent(String(contractId)) + '&download=1';
    }

    var api = {
        MODAL_ID: MODAL_ID,
        payload: payload,
        missingText: missingText,
        canDownloadCurrent: canDownloadCurrent,
        currentDownloadUrl: currentDownloadUrl,
    };

    if (!win || !win.document) {
        return api;
    }

    var doc = win.document;
    var S = { template: null, sample: null, branchId: null, branchTouched: false, mode: 'blank', seq: 0, searchSeq: 0, timer: null, results: [] };
    var E = {};

    api.current = function () {
        return { sample: S.sample, branchId: S.branchId, branchTouched: S.branchTouched };
    };

    function q(selector) {
        return E.modal.querySelector(selector);
    }

    function http() {
        return win.ContractEditor.http.request;
    }

    function setMode(mode) {
        S.mode = mode;
        Array.prototype.slice.call(E.modal.querySelectorAll('[data-preview-mode]')).forEach(function (input) {
            input.checked = input.value === mode;
        });
        E.sampleBox.classList.toggle('opacity-50', mode !== 'sample');
        E.sampleInput.disabled = mode !== 'sample';
    }

    function updateDownloads() {
        E.blankDownload.href = String(E.modal.getAttribute('data-blank-url')).replace('__ID__', encodeURIComponent(String(S.template.id)));
        var can = canDownloadCurrent(S.template, S.sample, S.mode);
        E.currentDownload.classList.toggle('hidden', !can);
        if (can) {
            E.currentDownload.href = currentDownloadUrl(E.modal.getAttribute('data-current-url'), S.template.id, S.sample.contract_id);
        }
    }

    function render() {
        if (!S.template) {
            return;
        }
        updateDownloads();
        var seq = ++S.seq;
        E.paper.setAttribute('aria-busy', 'true');
        http()(E.modal.getAttribute('data-preview-url'), {
            method: 'POST',
            body: payload({ html: S.template.html, templateId: S.template.id, branchId: S.branchId, mode: S.mode, sample: S.sample }),
        }).then(function (json) {
            if (seq !== S.seq) {
                return;
            }
            E.paper.textContent = '';
            E.paper.appendChild(win.ContractEditorPaste.previewFragment(doc, json.html));
            E.warning.classList.toggle('hidden', !json.company_missing);
            E.missing.textContent = missingText(json.missing_fields);
            E.companyLink.href = json.company_url;
            E.error.classList.add('hidden');
        }).catch(function (error) {
            if (seq === S.seq) {
                E.error.textContent = error.message;
                E.error.classList.remove('hidden');
            }
        }).then(function () {
            if (seq === S.seq) {
                E.paper.removeAttribute('aria-busy');
            }
        });
    }

    function closeList() {
        E.list.classList.add('hidden');
        E.sampleInput.setAttribute('aria-expanded', 'false');
        E.sampleInput.removeAttribute('aria-activedescendant');
    }

    function showResults(items) {
        S.results = items;
        E.list.textContent = '';
        if (!items.length) {
            var empty = doc.createElement('li');
            empty.className = 'ce-empty';
            empty.textContent = 'Không tìm thấy nhân viên.';
            E.list.appendChild(empty);
        }
        items.forEach(function (item, i) {
            var li = doc.createElement('li');
            li.id = 'contract-preview-option-' + i;
            li.setAttribute('role', 'option');
            li.setAttribute('aria-selected', 'false');
            li.setAttribute('data-sample-index', String(i));
            li.className = 'ce-option';
            li.textContent = item.label + (item.contract_id ? '' : ' · chưa có hợp đồng');
            E.list.appendChild(li);
        });
        E.list.classList.remove('hidden');
        E.sampleInput.setAttribute('aria-expanded', 'true');
    }

    function search() {
        var seq = ++S.searchSeq;
        var url = E.modal.getAttribute('data-samples-url') + '?q=' + encodeURIComponent(E.sampleInput.value.trim());
        http()(url).then(function (json) {
            if (seq === S.searchSeq) {
                showResults(json.data || []);
            }
        }).catch(function (error) {
            if (seq === S.searchSeq) {
                E.error.textContent = error.message;
                E.error.classList.remove('hidden');
            }
        });
    }

    function choose(index) {
        var item = S.results[index];
        if (!item) {
            return;
        }
        S.sample = item;
        E.sampleInput.value = item.label;
        closeList();
        setMode('sample');
        render();
    }

    function moveActive(step) {
        var options = Array.prototype.slice.call(E.list.querySelectorAll('[role="option"]'));
        if (!options.length) {
            return;
        }
        var current = options.findIndex(function (o) { return o.getAttribute('aria-selected') === 'true'; });
        var next = (current + step + options.length) % options.length;
        options.forEach(function (o, i) { o.setAttribute('aria-selected', i === next ? 'true' : 'false'); });
        E.sampleInput.setAttribute('aria-activedescendant', options[next].id);
        options[next].scrollIntoView({ block: 'nearest' });
    }

    function bind() {
        E.company.addEventListener('change', function () {
            S.branchId = E.company.value;
            S.branchTouched = true;
            render();
        });
        Array.prototype.slice.call(E.modal.querySelectorAll('[data-preview-mode]')).forEach(function (input) {
            input.addEventListener('change', function () {
                setMode(input.value);
                if (input.value === 'sample' && !S.sample) {
                    E.sampleInput.focus();
                    search();
                    return;
                }
                render();
            });
        });
        E.sampleInput.addEventListener('input', function () {
            win.clearTimeout(S.timer);
            S.timer = win.setTimeout(search, 250);
        });
        E.sampleInput.addEventListener('focus', function () {
            if (E.list.classList.contains('hidden')) {
                search();
            }
        });
        E.sampleInput.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (E.list.classList.contains('hidden')) {
                    search();
                } else {
                    moveActive(event.key === 'ArrowDown' ? 1 : -1);
                }
            } else if (event.key === 'Enter') {
                event.preventDefault();
                var active = E.list.querySelector('[aria-selected="true"]');
                if (active) {
                    choose(Number(active.getAttribute('data-sample-index')));
                }
            } else if (event.key === 'Escape' && !E.list.classList.contains('hidden')) {
                event.preventDefault();
                event.stopPropagation();
                closeList();
            }
        });
        E.list.addEventListener('mousedown', function (event) {
            event.preventDefault();
        });
        E.list.addEventListener('click', function (event) {
            var option = event.target.closest('[data-sample-index]');
            if (option) {
                choose(Number(option.getAttribute('data-sample-index')));
            }
        });
        doc.addEventListener('click', function (event) {
            if (!E.sampleBox.contains(event.target)) {
                closeList();
            }
        });
        E.edit.addEventListener('click', function () {
            var id = S.template.id;
            win.closeModal(MODAL_ID);
            win.ContractEditor.open(id);
        });
    }

    function open(id) {
        if (!E.modal) {
            return;
        }
        win.openModal(MODAL_ID);
        var seq = ++S.seq;
        E.title.textContent = 'Xem trước mẫu';
        E.paper.textContent = 'Đang tải…';
        E.error.classList.add('hidden');
        http()(win.ContractEditor.urlFor(E.modal.getAttribute('data-editor-url'), id)).then(function (json) {
            if (seq !== S.seq) {
                return;
            }
            S.template = json;
            E.title.textContent = 'Xem trước: ' + json.name;
            var preferred = json.branch_id || (S.branchTouched && S.branchId) || (S.sample && S.sample.branch_id) || E.company.value;
            if (preferred && E.company.querySelector('option[value="' + String(Number(preferred)) + '"]')) {
                E.company.value = String(Number(preferred));
            }
            S.branchId = E.company.value;
            setMode(S.sample ? 'sample' : 'blank');
            render();
        }).catch(function (error) {
            if (seq === S.seq) {
                E.paper.textContent = '';
                E.error.textContent = error.message;
                E.error.classList.remove('hidden');
            }
        });
    }

    function init() {
        E.modal = doc.getElementById(MODAL_ID);
        if (!E.modal || !win.ContractEditor || !win.ContractEditorPaste) {
            return;
        }
        E.title = E.modal.querySelector('[data-preview-title]');
        E.company = E.modal.querySelector('[data-preview-company]');
        E.sampleBox = E.modal.querySelector('[data-preview-sample-box]');
        E.sampleInput = E.modal.querySelector('[data-preview-sample-input]');
        E.list = E.modal.querySelector('[data-preview-sample-list]');
        E.warning = E.modal.querySelector('[data-preview-warning]');
        E.missing = E.modal.querySelector('[data-preview-missing]');
        E.companyLink = E.modal.querySelector('[data-preview-company-link]');
        E.error = E.modal.querySelector('[data-preview-error]');
        E.paper = E.modal.querySelector('[data-preview-paper]');
        E.edit = E.modal.querySelector('[data-preview-edit]');
        E.blankDownload = E.modal.querySelector('[data-preview-blank-download]');
        E.currentDownload = E.modal.querySelector('[data-preview-current-download]');
        S.branchId = E.company.value;
        bind();
    }

    api.open = open;

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    return api;
});
