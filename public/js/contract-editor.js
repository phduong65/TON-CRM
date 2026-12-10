/*
 * Trình soạn mẫu hợp đồng — khung modal, thanh công cụ, bảng trường, xem trước, lưu.
 * Phụ thuộc (nạp trước, xem templates.blade.php): ContractEditorHistory, ContractEditorFields,
 *   ContractEditorBlocks, ContractEditorTable, ContractEditorPaste. ContractTemplatePreview (nạp sau) đọc lúc chạy.
 * Phần thuần (kiểm thử Node): MODAL_ID, MAX_TEXT, formatNumber, formatCounter, visibleTextLength, urlFor, firstError.
 * Không dùng framework; modal mở/đóng bằng openModal/closeModal của layout (classList). execCommand chỉ cho B/I/U và danh sách.
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory(null);
    } else {
        root.ContractEditor = factory(root);
    }
})(typeof self !== 'undefined' ? self : this, function (win) {
    'use strict';

    var MODAL_ID = 'contract-template-editor';
    var MAX_TEXT = 100000;

    function formatNumber(n) {
        var v = Math.max(0, Math.floor(Number(n) || 0));
        return String(v).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function formatCounter(fields, chars) {
        return formatNumber(fields) + ' trường ghép · ' + formatNumber(chars) + ' ký tự';
    }

    /** Số ký tự chữ hiển thị, cùng cách đếm với ContractTemplateRequest::plainText() (gộp khoảng trắng, đếm theo ký tự). */
    function visibleTextLength(text) {
        return Array.from(String(text == null ? '' : text).replace(/[\s ]+/g, ' ').trim()).length;
    }

    function urlFor(template, id) {
        return String(template || '').replace('__ID__', encodeURIComponent(String(id)));
    }

    /** Thông báo lỗi đầu tiên từ JSON lỗi của Laravel (422) hoặc thông báo mặc định. */
    function firstError(json, fallback) {
        if (json && json.errors && typeof json.errors === 'object') {
            var keys = Object.keys(json.errors);
            for (var i = 0; i < keys.length; i++) {
                var list = json.errors[keys[i]];
                if (Array.isArray(list) && list.length) {
                    return String(list[0]);
                }
            }
        }
        if (json && typeof json.message === 'string' && json.message) {
            return json.message;
        }
        return fallback || 'Có lỗi xảy ra, vui lòng thử lại.';
    }

    /** Lỗi độ dài nội dung ('' nếu hợp lệ). Bỏ qua khi nội dung sẽ lấy từ file Word tải lên. */
    function contentLengthError(chars, readFromWord) {
        if (readFromWord) {
            return '';
        }
        if (chars === 0) {
            return 'Nội dung mẫu đang trống.';
        }
        if (chars > MAX_TEXT) {
            return 'Nội dung mẫu tối đa 100.000 ký tự chữ.';
        }
        return '';
    }

    function hasDocx(file) {
        var f = file && file.files && file.files[0];
        return !!(f && /\.docx$/i.test(f.name || ''));
    }

    var api = {
        contentLengthError: contentLengthError,
        hasDocx: hasDocx,
        MODAL_ID: MODAL_ID,
        MAX_TEXT: MAX_TEXT,
        formatNumber: formatNumber,
        formatCounter: formatCounter,
        visibleTextLength: visibleTextLength,
        urlFor: urlFor,
        firstError: firstError,
    };

    if (!win || !win.document) {
        return api;
    }

    // ── Trình duyệt ─────────────────────────────────────────────────────

    var doc = win.document;
    var History = win.ContractEditorHistory;
    var Fields = win.ContractEditorFields;
    var Blocks = win.ContractEditorBlocks;
    var Table = win.ContractEditorTable;
    var Paste = win.ContractEditorPaste;

    var S = {
        ready: false,
        catalog: null,
        templateId: null,
        history: null,
        savedHtml: '',
        dirty: false,
        savedRange: null,
        recordTimer: null,
        loadSeq: 0,
        previewSeq: 0,
        popover: null,
        chipMenu: null,
    };
    var E = {};

    function q(selector) {
        return E.modal.querySelector(selector);
    }

    function qa(selector) {
        return Array.prototype.slice.call(E.modal.querySelectorAll(selector));
    }

    function csrf() {
        var meta = doc.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    /** fetch JSON có CSRF; ném Error với thông báo tiếng Việt theo mã lỗi. */
    function request(url, options) {
        var opts = options || {};
        var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        if (opts.body !== undefined) {
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-TOKEN'] = csrf();
        }
        return win.fetch(url, {
            method: opts.method || 'GET',
            headers: headers,
            credentials: 'same-origin',
            body: opts.body !== undefined ? JSON.stringify(opts.body) : undefined,
        }).then(function (response) {
            return response.json().catch(function () { return null; }).then(function (json) {
                if (response.ok) {
                    return json;
                }
                var message = response.status === 403 ? 'Bạn không có quyền thực hiện thao tác này.'
                    : response.status === 419 || response.status === 401 ? 'Phiên đăng nhập đã hết, hãy tải lại trang.'
                        : response.status === 404 ? 'Không tìm thấy dữ liệu.'
                            : firstError(json);
                throw new Error(message);
            });
        });
    }
    api.http = { request: request };

    function isOpen() {
        return !!E.modal && !E.modal.classList.contains('hidden');
    }

    function showError(message) {
        E.clientError.textContent = message || '';
        E.clientError.classList.toggle('hidden', !message);
    }

    // ── Nội dung trang ──────────────────────────────────────────────────

    function setPageHtml(html) {
        E.page.textContent = '';
        E.page.appendChild(Paste.toFragment(doc, Paste.sanitizeHtml(html || '<p><br></p>', S.catalog)));
        Blocks.ensureParagraphs(E.page);
        Fields.decorate(E.page, S.catalog);
    }

    /** HTML để lưu: bỏ thuộc tính chỉ dùng khi soạn (class, draggable, title) rồi lọc lại. */
    function serialize() {
        var clone = E.page.cloneNode(true);
        Array.prototype.slice.call(clone.querySelectorAll('[class],[draggable],[title]')).forEach(function (el) {
            el.removeAttribute('class');
            el.removeAttribute('draggable');
            el.removeAttribute('title');
        });
        return Paste.sanitizeHtml(clone.innerHTML, S.catalog);
    }

    function textLength() {
        return visibleTextLength(E.page.textContent);
    }

    function updateCounter() {
        var chars = textLength();
        E.counter.textContent = formatCounter(E.page.querySelectorAll('span[data-field]').length, chars)
            + (S.dirty ? ' · Chưa lưu' : '');
        E.counter.classList.toggle('is-over', chars > MAX_TEXT);
    }

    function updateHistoryButtons() {
        E.undo.disabled = !History.canUndo(S.history);
        E.redo.disabled = !History.canRedo(S.history);
    }

    function record() {
        if (S.recordTimer) {
            win.clearTimeout(S.recordTimer);
            S.recordTimer = null;
        }
        var html = serialize();
        S.history = History.push(S.history, html);
        S.dirty = html !== S.savedHtml;
        updateHistoryButtons();
        updateCounter();
    }

    function scheduleRecord() {
        if (S.recordTimer) {
            win.clearTimeout(S.recordTimer);
        }
        S.recordTimer = win.setTimeout(record, 400);
    }

    function changed() {
        S.dirty = true;
        scheduleRecord();
        updateCounter();
        updateToolbarState();
    }

    function restoreHistory(next) {
        if (S.recordTimer) {
            record();
        }
        if (next === S.history) {
            return;
        }
        S.history = next;
        setPageHtml(History.current(S.history));
        S.dirty = History.current(S.history) !== S.savedHtml;
        updateHistoryButtons();
        updateCounter();
        Blocks.placeCaretAtEnd(E.page.lastElementChild || E.page);
    }

    function undo() {
        if (S.recordTimer) {
            record();
        }
        restoreHistory(History.undo(S.history));
    }

    function redo() {
        restoreHistory(History.redo(S.history));
    }

    // ── Vùng chọn ───────────────────────────────────────────────────────

    function pageRange() {
        var selection = doc.getSelection();
        if (selection && selection.rangeCount > 0) {
            var range = selection.getRangeAt(0);
            if (E.page.contains(range.commonAncestorContainer)) {
                return range;
            }
        }
        return null;
    }

    /** Khôi phục vùng chọn cuối cùng trong trang (khi bấm nút/ô chọn làm mất focus). */
    function restoreSelection() {
        var range = pageRange();
        if (range) {
            return range;
        }
        E.page.focus({ preventScroll: true });
        var selection = doc.getSelection();
        selection.removeAllRanges();
        if (S.savedRange && E.page.contains(S.savedRange.startContainer)) {
            selection.addRange(S.savedRange);
        } else {
            Blocks.placeCaretAtEnd(E.page.lastElementChild || E.page);
        }
        return pageRange();
    }

    function updateToolbarState() {
        if (!isOpen()) {
            return;
        }
        var inPage = !!pageRange();
        ['bold', 'italic', 'underline', 'insertUnorderedList', 'insertOrderedList'].forEach(function (cmd) {
            var button = q('[data-cmd="' + cmd + '"]');
            var on = false;
            try {
                on = inPage && doc.queryCommandState(cmd);
            } catch (e) {
                on = false;
            }
            button.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        var align = inPage ? Blocks.currentAlign(E.page) : '';
        qa('[data-cmd="align"]').forEach(function (button) {
            button.setAttribute('aria-pressed', button.getAttribute('data-arg') === align ? 'true' : 'false');
        });
        if (inPage) {
            E.blockSelect.value = Blocks.currentBlockTag(E.page);
            Blocks.syncSelect(E.fontSize, Blocks.currentFontSize(E.page), function (v) { return v + ' pt'; });
            if (E.fontFamily) { Blocks.syncSelect(E.fontFamily, Blocks.currentFontFamily(E.page)); }
        }
        qa('[data-color-bar]').forEach(function (bar) {
            var prop = bar.getAttribute('data-color-bar');
            var value = inPage ? Blocks.currentColor(E.page, prop) : '';
            bar.style.background = value && value !== 'transparent' ? value : (prop === 'color' ? '#000000' : '#fff59d');
        });
        var condition = inPage ? Blocks.conditionOf(E.page) : '';
        q('[data-cmd="condition"]').setAttribute('aria-pressed', condition ? 'true' : 'false');
        E.tableTools.classList.toggle('hidden', !(inPage && Table.currentCell(E.page)));
    }

    // ── Chèn nội dung ───────────────────────────────────────────────────

    function topBlockOf(node) {
        var el = node && node.nodeType === 1 ? node : (node ? node.parentNode : null);
        while (el && el.parentNode !== E.page) {
            el = el.parentNode;
        }
        return el && el !== E.page ? el : null;
    }

    /** Chèn HTML đã lọc tại con trỏ: inline → tại chỗ; khối → sau khối hiện tại (thay khối nếu khối đó trống). */
    function insertFragment(result) {
        if (!result || !result.html) {
            return;
        }
        var range = restoreSelection();
        var fragment = Paste.toFragment(doc, result.html);
        var last = fragment.lastChild;
        if (!result.block) {
            range.deleteContents();
            range.insertNode(fragment);
            if (last) {
                Fields.placeCaretAfter(last);
            }
        } else {
            range.deleteContents();
            var top = topBlockOf(range.startContainer);
            if (top && Blocks.isEmptyBlock(top)) {
                E.page.replaceChild(fragment, top);
            } else if (top) {
                E.page.insertBefore(fragment, top.nextSibling);
            } else {
                E.page.appendChild(fragment);
            }
            Blocks.ensureParagraphs(E.page);
            if (last && last.nodeType === 1) {
                Blocks.placeCaretAtEnd(last);
            }
        }
        Fields.decorate(E.page, S.catalog);
        changed();
    }

    function insertField(key) {
        var chip = Fields.createChip(doc, S.catalog, key);
        if (!chip) {
            return;
        }
        Fields.insertNode(restoreSelection(), chip);
        changed();
    }

    // ── Thanh công cụ & popover ─────────────────────────────────────────

    function closePopover() {
        if (S.popover) {
            S.popover.classList.add('hidden');
            S.popover = null;
        }
        if (S.chipMenu && S.chipMenu.isOpen()) {
            S.chipMenu.close();
        }
    }

    function openPopover(name, anchor) {
        closePopover();
        var popover = q('[data-editor-popover="' + name + '"]');
        S.popover = popover;
        Fields.positionNear(popover, anchor);
        var first = popover.querySelector('select,input,button');
        if (first) {
            first.focus();
        }
    }

    function runCommand(button) {
        var cmd = button.getAttribute('data-cmd');
        if (cmd === 'undo') {
            undo();
            return;
        }
        if (cmd === 'redo') {
            redo();
            return;
        }
        restoreSelection();
        if (cmd === 'bold' || cmd === 'italic' || cmd === 'underline' || cmd === 'insertUnorderedList' || cmd === 'insertOrderedList') {
            doc.execCommand('styleWithCSS', false, false);
            doc.execCommand(cmd, false, null);
            changed();
        } else if (cmd === 'align') {
            if (Blocks.setAlign(E.page, button.getAttribute('data-arg'))) {
                changed();
            }
        } else if (cmd === 'condition') {
            S.savedRange = pageRange() ? pageRange().cloneRange() : S.savedRange;
            q('[data-condition-select]').value = Blocks.conditionOf(E.page);
            openPopover('condition', button);
        } else if (cmd === 'table') {
            S.savedRange = pageRange() ? pageRange().cloneRange() : S.savedRange;
            openPopover('table', button);
        }
    }

    function bindToolbar() {
        E.toolbar.addEventListener('mousedown', function (event) {
            if (event.target.closest('button')) {
                event.preventDefault();
            }
        });
        E.toolbar.addEventListener('click', function (event) {
            var button = event.target.closest('button[data-cmd],button[data-table-action]');
            if (!button || button.disabled) {
                return;
            }
            if (button.hasAttribute('data-table-action')) {
                restoreSelection();
                if (Table.apply(E.page, button.getAttribute('data-table-action'))) {
                    changed();
                }
                return;
            }
            runCommand(button);
        });
        // Phím mũi tên trái/phải di chuyển giữa các nút (role=toolbar).
        E.toolbar.addEventListener('keydown', function (event) {
            if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
                return;
            }
            var items = Array.prototype.slice.call(E.toolbar.querySelectorAll('button:not([disabled]),select')).filter(function (el) {
                return el.offsetParent !== null;
            });
            var i = items.indexOf(doc.activeElement);
            if (i === -1 || doc.activeElement.tagName === 'SELECT') {
                return;
            }
            event.preventDefault();
            items[(i + (event.key === 'ArrowRight' ? 1 : -1) + items.length) % items.length].focus();
        });
        // Màu chữ / màu nền (dùng chung thanh công cụ <x-doc.toolbar> với văn bản hợp đồng).
        E.toolbar.addEventListener('input', function (event) {
            var input = event.target.closest('input[data-color]');
            if (!input) {
                return;
            }
            restoreSelection();
            if (Blocks.setColor(E.page, input.getAttribute('data-color'), input.value)) {
                changed();
            }
        });
        E.toolbar.addEventListener('click', function (event) {
            if (!event.target.closest('[data-color-reset]')) {
                return;
            }
            restoreSelection();
            var a = Blocks.setColor(E.page, 'color', '#000000');
            var b = Blocks.setColor(E.page, 'background-color', 'transparent');
            if (a || b) {
                changed();
            }
        });
        E.blockSelect.addEventListener('change', function () {
            restoreSelection();
            if (Blocks.setBlockType(E.page, E.blockSelect.value)) {
                changed();
            }
        });
        E.fontSize.addEventListener('change', function () {
            if (!E.fontSize.value) {
                return;
            }
            restoreSelection();
            if (Blocks.setFontSize(E.page, E.fontSize.value)) {
                changed();
            }
        });

        if (E.fontFamily) {
            E.fontFamily.addEventListener('change', function () {
                if (!E.fontFamily.value) {
                    return;
                }
                restoreSelection();
                if (Blocks.setFontFamily(E.page, E.fontFamily.value)) {
                    changed();
                }
            });
        }

        q('[data-condition-apply]').addEventListener('click', function () {
            var key = q('[data-condition-select]').value;
            closePopover();
            restoreSelection();
            if (key && Blocks.applyCondition(E.page, key)) {
                changed();
            }
        });
        q('[data-condition-remove]').addEventListener('click', function () {
            closePopover();
            restoreSelection();
            if (Blocks.removeCondition(E.page)) {
                changed();
            }
        });
        q('[data-table-insert]').addEventListener('click', function () {
            var rows = q('[data-table-rows]').value;
            var cols = q('[data-table-cols]').value;
            closePopover();
            Table.insertTable(E.page, rows, cols, restoreSelection());
            changed();
        });
        qa('[data-popover-cancel]').forEach(function (button) {
            button.addEventListener('click', function () {
                closePopover();
                restoreSelection();
            });
        });
    }

    // ── Trang soạn ──────────────────────────────────────────────────────

    function bindPage() {
        E.page.addEventListener('input', function () {
            Fields.convertTypedToken(E.page, S.catalog);
            if (!E.page.firstElementChild) {
                Blocks.ensureParagraphs(E.page);
            }
            changed();
        });
        E.page.addEventListener('keydown', function (event) {
            var mod = event.ctrlKey || event.metaKey;
            if (!mod) {
                return;
            }
            var key = event.key.toLowerCase();
            if (key === 'z' && !event.shiftKey) {
                event.preventDefault();
                undo();
            } else if (key === 'y' || (key === 'z' && event.shiftKey)) {
                event.preventDefault();
                redo();
            } else if (key === 'b' || key === 'i' || key === 'u') {
                event.preventDefault();
                doc.execCommand('styleWithCSS', false, false);
                doc.execCommand(key === 'b' ? 'bold' : key === 'i' ? 'italic' : 'underline', false, null);
                changed();
            }
        });
        E.page.addEventListener('paste', function (event) {
            insertFragment(Paste.handlePaste(event, S.catalog));
        });
        Fields.bindDragAndDrop(E.page, S.catalog, changed);
        S.chipMenu = Fields.bindChipMenu(E.page, q('[data-editor-popover="chip"]'), S.catalog, changed);
        doc.addEventListener('selectionchange', function () {
            var range = pageRange();
            if (range) {
                S.savedRange = range.cloneRange();
            }
            updateToolbarState();
        });
    }

    // ── Bảng trường & tab ───────────────────────────────────────────────

    function renderFields() {
        var list = E.fieldList;
        list.textContent = '';
        var groups = Fields.filter(S.catalog, E.fieldSearch.value);
        if (!groups.length) {
            var empty = doc.createElement('p');
            empty.className = 'ce-empty';
            empty.textContent = 'Không có trường nào khớp từ khóa.';
            list.appendChild(empty);
            return;
        }
        groups.forEach(function (group) {
            var section = doc.createElement('div');
            section.className = 'ce-group';
            var title = doc.createElement('p');
            title.className = 'ce-group-title';
            title.textContent = group.label;
            section.appendChild(title);
            group.fields.forEach(function (field) {
                var button = doc.createElement('button');
                button.type = 'button';
                button.className = 'ce-field';
                button.draggable = true;
                button.setAttribute('data-field-key', field.key);
                button.setAttribute('aria-label', 'Chèn trường ' + field.label);
                var label = doc.createElement('span');
                label.textContent = field.label;
                var code = doc.createElement('code');
                code.textContent = '{{' + field.key + '}}';
                button.appendChild(label);
                button.appendChild(code);
                section.appendChild(button);
            });
            list.appendChild(section);
        });
    }

    function bindPanel() {
        E.fieldSearch.addEventListener('input', renderFields);
        E.fieldList.addEventListener('mousedown', function (event) {
            if (event.target.closest('[data-field-key]')) {
                event.preventDefault();
            }
        });
        E.fieldList.addEventListener('click', function (event) {
            var button = event.target.closest('[data-field-key]');
            if (button) {
                insertField(button.getAttribute('data-field-key'));
            }
        });
        E.fieldList.addEventListener('dragstart', function (event) {
            var button = event.target.closest('[data-field-key]');
            if (!button) {
                return;
            }
            event.dataTransfer.effectAllowed = 'copy';
            event.dataTransfer.setData(Fields.FIELD_TYPE, button.getAttribute('data-field-key'));
        });

        var tabs = qa('[data-editor-tab]');
        function select(tab, focus) {
            tabs.forEach(function (t) {
                var on = t === tab;
                t.setAttribute('aria-selected', on ? 'true' : 'false');
                t.tabIndex = on ? 0 : -1;
                q('#' + t.getAttribute('aria-controls')).classList.toggle('hidden', !on);
            });
            if (focus) {
                tab.focus();
            }
            if (tab.getAttribute('data-editor-tab') === 'preview') {
                refreshPreview();
            }
        }
        tabs.forEach(function (tab, i) {
            tab.addEventListener('click', function () { select(tab, false); });
            tab.addEventListener('keydown', function (event) {
                var step = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
                if (event.key === 'Home') {
                    event.preventDefault();
                    select(tabs[0], true);
                } else if (event.key === 'End') {
                    event.preventDefault();
                    select(tabs[tabs.length - 1], true);
                } else if (step) {
                    event.preventDefault();
                    select(tabs[(i + step + tabs.length) % tabs.length], true);
                }
            });
        });
        api.selectTab = function (name) {
            var tab = q('[data-editor-tab="' + name + '"]');
            if (tab) {
                select(tab, false);
            }
        };
        q('[data-preview-refresh]').addEventListener('click', refreshPreview);
    }

    function previewState() {
        var P = win.ContractTemplatePreview;
        return P && typeof P.current === 'function' ? P.current() : { sample: null, branchId: null };
    }

    function refreshPreview() {
        var state = previewState();
        var branchId = E.branch.value || (state.branchTouched ? state.branchId : null) || E.modal.getAttribute('data-default-branch') || null;
        var body = { html: serialize(), template_id: S.templateId || null, branch_id: branchId ? Number(branchId) : null };
        if (state.sample) {
            body.contract_id = state.sample.contract_id || null;
            body.employee_id = state.sample.contract_id ? null : state.sample.employee_id;
            E.previewSample.textContent = 'Người mẫu: ' + state.sample.label;
        } else {
            body.blank = true;
            E.previewSample.textContent = 'Mẫu trống (chọn người mẫu ở nút "Xem trước" ngoài danh sách mẫu).';
        }
        var seq = ++S.previewSeq;
        E.preview.setAttribute('aria-busy', 'true');
        request(E.modal.getAttribute('data-preview-url'), { method: 'POST', body: body }).then(function (json) {
            if (seq !== S.previewSeq) {
                return;
            }
            E.preview.textContent = '';
            E.preview.appendChild(Paste.previewFragment(doc, json.html));
            E.previewWarning.classList.toggle('hidden', !json.company_missing);
            E.previewMissing.textContent = win.ContractTemplatePreview ? win.ContractTemplatePreview.missingText(json.missing_fields) : '';
            E.previewCompanyLink.href = json.company_url;
        }).catch(function (error) {
            if (seq === S.previewSeq) {
                E.preview.textContent = error.message;
            }
        }).then(function () {
            if (seq === S.previewSeq) {
                E.preview.removeAttribute('aria-busy');
            }
        });
    }

    // ── Lưu ─────────────────────────────────────────────────────────────

    function reenableSubmit() {
        win.setTimeout(function () {
            E.save.disabled = E.save.hasAttribute('data-readonly');
            E.save.removeAttribute('aria-busy');
        }, 0);
    }

    function validate() {
        if (!E.name.value.trim()) {
            return 'Nhập tên mẫu.';
        }
        if (!qa('input[name="type_codes[]"]:checked').length) {
            return 'Chọn ít nhất một loại hợp đồng.';
        }
        var readWord = q('input[name="read_word_content"]');
        return contentLengthError(textLength(), !!(readWord && readWord.checked && hasDocx(E.file)));
    }

    function bindForm() {
        E.form.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && event.target.tagName === 'INPUT' && event.target.type !== 'file') {
                event.preventDefault();
            }
        });
        E.form.addEventListener('submit', function (event) {
            if (S.recordTimer) {
                record();
            }
            var error = validate();
            if (error) {
                event.preventDefault();
                showError(error);
                reenableSubmit();
                return;
            }
            showError('');
            E.content.value = serialize();
            S.dirty = false;
        });
    }

    // ── Mở / đóng ───────────────────────────────────────────────────────

    function closeNow() {
        closePopover();
        S.dirty = false;
        S.loadSeq++;
        win.closeModal(MODAL_ID);
    }

    function requestClose() {
        if (!S.dirty) {
            closeNow();
            return;
        }
        if (!win.DocGuard) {
            if (win.confirm('Mẫu có thay đổi chưa lưu. Đóng và bỏ các thay đổi?')) { closeNow(); }
            return;
        }
        win.DocGuard.confirm({ title: 'Đóng mà không lưu?', message: 'Nội dung mẫu đã sửa sẽ mất.' }).then(function (ok) {
            if (ok) { closeNow(); }
        });
    }

    function setSelectValues(select, values) {
        var wanted = (values || []).map(String);
        Array.prototype.slice.call(select.options).forEach(function (option) {
            option.selected = wanted.indexOf(option.value) !== -1;
        });
    }

    /** Điền form + trang. data: { id, name, branch_id, employment_group, type_codes, team_ids, position_ids, html,
     *  converted, file_name, writable, update_url } (dạng JSON của endpoint editor hoặc dữ liệu old input). */
    function fill(data) {
        var editing = !!data.id;
        S.templateId = editing ? data.id : null;
        E.heading.textContent = editing ? 'Sửa mẫu: ' + data.name : 'Tạo mẫu hợp đồng';
        E.form.action = editing ? data.update_url : E.modal.getAttribute('data-store-url');
        E.method.disabled = !editing;
        E.templateIdInput.value = editing ? data.id : '';
        E.name.value = data.name || '';
        E.branch.value = data.branch_id == null ? (E.branch.querySelector('option[value=""]') ? '' : E.branch.value) : String(data.branch_id);
        E.group.value = data.employment_group || 'all';
        var types = (data.type_codes || []).map(String);
        qa('input[name="type_codes[]"]').forEach(function (input) {
            input.checked = types.indexOf(input.value) !== -1;
        });
        qa('[data-legacy-type]').forEach(function (label) {
            label.classList.toggle('hidden', types.indexOf(label.querySelector('input').value) === -1);
        });
        setSelectValues(E.teams, data.team_ids);
        setSelectValues(E.positions, data.position_ids);
        E.fileName.textContent = data.file_name ? 'Tệp gốc: ' + data.file_name : '';
        E.file.value = '';
        E.converted.classList.toggle('hidden', !data.converted);
        var readonly = data.writable === false;
        E.save.toggleAttribute('data-readonly', readonly);
        E.save.disabled = readonly;
        showError(readonly ? 'Mẫu dùng chung chỉ người quản lý toàn hệ thống được sửa. Hãy nhân bản mẫu để chỉnh.' : '');
        setPageHtml(data.html);
        S.savedHtml = serialize();
        S.history = History.reset(History.create(), S.savedHtml);
        S.dirty = false;
        updateHistoryButtons();
        updateCounter();
        api.selectTab('fields');
        E.loadError.classList.add('hidden');
    }

    function show() {
        E.serverErrors.classList.add('hidden');
        E.loadError.classList.add('hidden');
        win.openModal(MODAL_ID);
    }

    function open(id) {
        if (!S.ready) {
            return;
        }
        show();
        var seq = ++S.loadSeq;
        E.page.setAttribute('aria-busy', 'true');
        E.page.textContent = 'Đang tải mẫu…';
        request(urlFor(E.modal.getAttribute('data-editor-url'), id)).then(function (json) {
            if (seq === S.loadSeq) {
                fill(json);
                E.page.focus({ preventScroll: true });
            }
        }).catch(function (error) {
            if (seq === S.loadSeq) {
                E.page.textContent = '';
                E.loadError.textContent = error.message;
                E.loadError.classList.remove('hidden');
            }
        }).then(function () {
            E.page.removeAttribute('aria-busy');
        });
    }

    function openNew(options) {
        if (!S.ready) {
            return;
        }
        show();
        S.loadSeq++;
        fill({ id: null, name: '', branch_id: E.modal.getAttribute('data-default-branch') || null, employment_group: 'all',
            type_codes: [], team_ids: [], position_ids: [], html: '<p><br></p>', converted: false, writable: true });
        if (options && options.upload) {
            E.advanced.open = true;
            E.file.focus();
        } else {
            E.name.focus();
        }
    }

    /** Sau lỗi xác thực phía máy chủ: mở lại modal với dữ liệu người dùng vừa nhập. */
    function restoreOld() {
        var node = doc.getElementById('contract-editor-old');
        if (!node) {
            return;
        }
        var old;
        try {
            old = JSON.parse(node.textContent);
        } catch (e) {
            return;
        }
        win.openModal(MODAL_ID);
        fill({ id: old.template_id ? Number(old.template_id) : null, name: old.name, branch_id: old.branch_id, employment_group: old.employment_group,
            type_codes: old.type_codes, team_ids: old.team_ids, position_ids: old.position_ids, html: old.html,
            update_url: old.update_url, converted: false, writable: true });
        E.serverErrors.classList.remove('hidden');
        S.dirty = true;
        updateCounter();
    }

    function init() {
        E.modal = doc.getElementById(MODAL_ID);
        var catalogNode = doc.getElementById('contract-field-catalog');
        if (!E.modal || !catalogNode || !History || !Fields || !Blocks || !Table || !Paste) {
            return;
        }
        S.catalog = Fields.buildCatalog(JSON.parse(catalogNode.textContent));
        E.form = q('[data-editor-form]');
        E.method = q('[data-editor-method]');
        E.templateIdInput = q('[data-editor-template-id]');
        E.content = q('[data-editor-content]');
        E.heading = q('[data-editor-heading]');
        E.serverErrors = q('[data-editor-server-errors]');
        E.loadError = q('[data-editor-load-error]');
        E.clientError = q('[data-editor-client-error]');
        E.name = q('[data-editor-name]');
        E.branch = q('[data-editor-branch]');
        E.group = q('[data-editor-group]');
        E.teams = q('[data-editor-teams]');
        E.positions = q('[data-editor-positions]');
        E.advanced = q('[data-editor-advanced]');
        E.file = q('[data-editor-file]');
        E.fileName = q('[data-editor-file-name]');
        E.toolbar = q('[data-editor-toolbar]');
        E.undo = q('[data-cmd="undo"]');
        E.redo = q('[data-cmd="redo"]');
        E.blockSelect = q('[data-block-select]');
        E.fontSize = q('[data-font-size]');
        E.fontFamily = q('[data-font-family]');
        E.tableTools = q('[data-table-tools]');
        E.converted = q('[data-editor-converted]');
        E.page = q('[data-editor-page]');
        E.fieldSearch = q('[data-field-search]');
        E.fieldList = q('[data-field-list]');
        E.preview = q('[data-editor-preview]');
        E.previewSample = q('[data-editor-preview-sample]');
        E.previewWarning = q('[data-editor-preview-warning]');
        E.previewMissing = q('[data-editor-preview-missing]');
        E.previewCompanyLink = q('[data-editor-preview-company]');
        E.counter = q('[data-editor-counter]');
        E.save = q('[data-editor-save]');

        Fields.fillFieldSelect(q('[data-condition-select]'), S.catalog, true);
        S.history = History.create();
        bindToolbar();
        bindPage();
        bindPanel();
        bindForm();
        renderFields();
        qa('[data-editor-close]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault();
                requestClose();
            });
        });
        // Bắt Escape trước layout và modal-keys.js: đóng popover trước, hỏi xác nhận nếu chưa lưu.
        win.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape' || !isOpen()) {
                return;
            }
            event.preventDefault();
            event.stopImmediatePropagation();
            if (S.popover || (S.chipMenu && S.chipMenu.isOpen())) {
                closePopover();
                restoreSelection();
            } else {
                requestClose();
            }
        }, true);
        win.addEventListener('beforeunload', function (event) {
            if (isOpen() && S.dirty) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
        S.ready = true;
        restoreOld();
    }

    api.open = open;
    api.openNew = openNew;
    api.isOpen = isOpen;
    api.selectTab = function () {};
    api.init = init;

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    return api;
});
