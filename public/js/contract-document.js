/*
 * Modal "Văn bản" của hợp đồng (Vanilla JS). Ba việc, tách bạch:
 *  1) Xem văn bản đúng thể thức A4 (tải khi mở) — thu phóng bằng DocZoom (doc-zoom.js).
 *  2) "Điền thông tin": chỉ nhập giá trị cho các trường có sẵn (data-field), nội dung hợp đồng không đổi.
 *  3) "Tuỳ chỉnh bản này": sửa tự do bằng ContractDocEditor (contract-doc-editor.js) — cùng thanh công cụ <x-doc.toolbar>
 *     với trình soạn mẫu; chỉ áp dụng cho hợp đồng/nhân viên này, không ảnh hưởng mẫu chung.
 */
(function () {
    'use strict';
    var csrf = document.querySelector('meta[name="csrf-token"]');
    var GROUPS = { company: 'Công ty', employee: 'Người lao động', contract: 'Hợp đồng' };
    var state = {}; // modalId -> {mode, data, backup, changed, editor}

    function parts(modalId) {
        var modal = document.getElementById(modalId);
        if (!modal) return null;
        var q = function (sel) { return modal.querySelector(sel); };
        return {
            modal: modal, body: q('[data-doc-body]'), paper: q('[data-doc-paper]'), stage: q('[data-doczoom-stage]'),
            hint: q('[data-doc-hint]'), badge: q('[data-doc-custom-badge]'), note: q('[data-doc-mode-note]'), error: q('[data-doc-error]'),
            toolbar: q('[data-doc-toolbar]'), panel: q('[data-doc-fill-panel]'), list: q('[data-doc-fill-list]'),
            layout: q('[data-doc-layout]'), missingCount: q('[data-doc-missing-count]'), onlyMissing: q('[data-doc-only-missing]'),
            btn: { fill: q('[data-doc-fill]'), customize: q('[data-doc-customize]'), reset: q('[data-doc-reset]'),
                   cancel: q('[data-doc-cancel]'), save: q('[data-doc-save]'), print: q('[data-doc-print]'), download: q('[data-doc-download]') },
            saveLabel: q('[data-doc-save-label]')
        };
    }

    function show(el, on) { if (el) el.classList.toggle('hidden', !on); }
    function fail(p, message) { p.error.textContent = message; show(p.error, true); }

    function setText(span, value, dots) {
        span.textContent = '';
        String(value === '' ? dots : value).split('\n').forEach(function (line, i) {
            if (i > 0) span.appendChild(document.createElement('br'));
            span.appendChild(document.createTextNode(line));
        });
    }

    function markMissing(p, on) {
        p.paper.querySelectorAll('span[data-field][data-empty]').forEach(function (s) { s.classList.toggle('cf-missing', on); });
    }

    function stopEditor(st) {
        if (st.editor) { st.editor.destroy(); st.editor = null; }
    }

    /** Có thay đổi chưa lưu không: đang tuỳ chỉnh (đã gõ/định dạng) hoặc đang điền thông tin (đã nhập ô nào đó). */
    function isDirty(modalId) {
        var st = state[modalId];
        if (!st || !st.data) return false;
        if (st.mode === 'customize') return !!st.dirty;
        if (st.mode === 'fill') return Object.keys(st.changed || {}).length > 0;
        return false;
    }

    /** Bỏ mọi thay đổi chưa lưu và quay về chế độ xem (dùng cho nút Hủy và khi đồng ý đóng mà không lưu). */
    function revert(modalId) {
        var p = parts(modalId), st = state[modalId];
        if (!p || !st || !st.data) return;
        stopEditor(st);
        p.paper.innerHTML = st.backup !== undefined ? st.backup : st.data.html;
        buildFillPanel(p, st);
        show(p.error, false);
        applyMode(modalId, 'view');
    }

    function applyMode(modalId, mode) {
        var p = parts(modalId), st = state[modalId];
        if (!p || !st) return;
        stopEditor(st);
        st.mode = mode;
        st.dirty = false;
        var d = st.data, view = mode === 'view';
        p.toolbar.setAttribute('data-doc-mode', mode);
        show(p.panel, mode === 'fill');
        p.layout.classList.toggle('has-panel', mode === 'fill');
        show(p.btn.fill, view && d.can_fill);
        show(p.btn.customize, view && d.can_customize);
        show(p.btn.reset, view && d.can_reset);
        show(p.btn.cancel, !view);
        show(p.btn.save, !view);
        show(p.btn.print, view);
        show(p.btn.download, view);
        show(p.badge, !!d.custom);
        p.saveLabel.textContent = mode === 'fill' ? 'Lưu thông tin' : 'Lưu bản riêng';
        markMissing(p, mode === 'fill');
        p.paper.removeAttribute('contenteditable');
        p.paper.querySelectorAll('span[data-field]').forEach(function (s) { s.setAttribute('contenteditable', 'false'); });
        p.note.textContent = '';
        show(p.note, false);
        if (window.DocZoom) window.DocZoom.refit(p.body);
        if (mode === 'customize') {
            p.paper.setAttribute('contenteditable', 'true');
            p.paper.setAttribute('role', 'textbox');
            p.paper.setAttribute('aria-multiline', 'true');
            p.paper.setAttribute('aria-label', 'Nội dung văn bản hợp đồng');
            p.paper.querySelectorAll('span[data-field]').forEach(function (s) { s.removeAttribute('contenteditable'); });
            p.note.textContent = 'Bạn đang sửa bản văn bản riêng của hợp đồng này. Thay đổi chỉ áp dụng cho nhân viên này, không ảnh hưởng mẫu chung hay hợp đồng khác. Muốn sửa mẫu chung, vào ';
            var a = document.createElement('a');
            a.href = p.body.dataset.docTemplatesUrl; a.textContent = 'Kho hợp đồng mẫu'; a.className = 'font-semibold underline';
            p.note.appendChild(a);
            p.note.appendChild(document.createTextNode('.'));
            show(p.note, true);
            st.editor = window.ContractDocEditor ? window.ContractDocEditor.attach({ page: p.paper, toolbar: p.toolbar, onChange: function () { st.dirty = true; } }) : null;
            p.paper.focus();
        }
    }

    function refreshMissing(p) {
        var n = 0;
        p.list.querySelectorAll('[data-doc-input]').forEach(function (i) { if (i.value.trim() === '') n++; });
        p.missingCount.textContent = n ? n + ' trường còn thiếu' : 'Đã đủ thông tin';
        p.missingCount.classList.toggle('text-emerald-600', n === 0);
        p.missingCount.classList.toggle('text-red-600', n > 0);
    }

    function filterFields(p) {
        var only = p.onlyMissing.checked;
        p.list.querySelectorAll('[data-doc-field]').forEach(function (w) { show(w, !only || w.dataset.initialMissing === '1'); });
    }

    function focusField(p, key, on) {
        p.paper.querySelectorAll('span[data-field]').forEach(function (s) { s.classList.remove('cf-active'); });
        if (!on) return;
        var spans = p.paper.querySelectorAll('span[data-field="' + key + '"]');
        spans.forEach(function (s) { s.classList.add('cf-active'); });
        if (spans[0]) {
            var r = spans[0].getBoundingClientRect(), sr = p.stage.getBoundingClientRect();
            p.stage.scrollTo({ top: p.stage.scrollTop + (r.top - sr.top) - p.stage.clientHeight / 2, behavior: 'smooth' });
        }
    }

    function buildFillPanel(p, st) {
        p.list.textContent = '';
        st.changed = {};
        var groups = {};
        (st.data.fields || []).forEach(function (f) { (groups[f.group] = groups[f.group] || []).push(f); });
        Object.keys(GROUPS).forEach(function (g) {
            if (!groups[g]) return;
            var h = document.createElement('p');
            h.className = 'text-xs font-bold uppercase tracking-wide text-slate-500';
            h.textContent = GROUPS[g];
            p.list.appendChild(h);
            groups[g].forEach(function (f) {
                var wrap = document.createElement('div');
                wrap.dataset.docField = f.key;
                wrap.dataset.initialMissing = f.missing ? '1' : '0';
                var id = p.modal.id + '-f-' + f.key;
                var label = document.createElement('label');
                label.className = 'form-label text-xs'; label.htmlFor = id; label.textContent = f.label;
                var input = document.createElement(f.multiline ? 'textarea' : 'input');
                input.className = 'form-input w-full text-sm'; input.id = id; input.value = f.value || '';
                input.dataset.docInput = f.key;
                if (f.multiline) input.rows = 3; else input.type = 'text';
                input.maxLength = 1000;
                input.placeholder = f.missing ? 'Chưa có — nhập để điền' : '';
                if (f.missing) input.classList.add('doc-field-missing');
                input.addEventListener('focus', function () { focusField(p, f.key, true); });
                input.addEventListener('blur', function () { focusField(p, f.key, false); });
                input.addEventListener('input', function () {
                    st.changed[f.key] = input.value;
                    var empty = input.value.trim() === '';
                    input.classList.toggle('doc-field-missing', empty);
                    p.paper.querySelectorAll('span[data-field="' + f.key + '"]').forEach(function (s) {
                        empty ? s.setAttribute('data-empty', '1') : s.removeAttribute('data-empty');
                        s.classList.toggle('cf-missing', empty);
                        setText(s, input.value.trim(), f.key.indexOf('_chu') > -1 ? 'ngày …… tháng …… năm ……' : '……………………');
                    });
                    refreshMissing(p);
                });
                wrap.appendChild(label); wrap.appendChild(input);
                p.list.appendChild(wrap);
            });
        });
        if (!p.list.children.length) {
            var none = document.createElement('p');
            none.className = 'text-xs text-slate-500'; none.textContent = 'Văn bản này không có trường nào để điền.';
            p.list.appendChild(none);
        }
        p.onlyMissing.checked = false;
        filterFields(p);
        refreshMissing(p);
    }

    function render(modalId, data) {
        var p = parts(modalId);
        var st = state[modalId] = state[modalId] || {};
        stopEditor(st);
        st.data = data;
        p.paper.innerHTML = data.html; // HTML đã được máy chủ lọc (ContractHtmlSanitizer)
        p.hint.textContent = data.custom
            ? 'Văn bản đã được tuỳ chỉnh riêng cho nhân viên này.'
            : (data.generated ? 'Bản xem trước dựng theo mẫu hợp đồng. Dấu chấm thể hiện thông tin chưa có.' : 'Văn bản hợp đồng đã lưu. Dấu chấm thể hiện thông tin chưa có.');
        buildFillPanel(p, st);
        show(p.error, false);
        applyMode(modalId, 'view');
    }

    function request(url, method, payload) {
        var opts = { method: method, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf ? csrf.content : '' } };
        if (payload !== undefined) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(payload); }
        return fetch(url, opts).then(function (r) {
            return r.json().then(function (data) { return { ok: r.ok, data: data }; }, function () { return { ok: r.ok, data: {} }; });
        });
    }

    function errorText(res) {
        var d = res.data || {};
        return d.message || (d.errors && Object.values(d.errors)[0][0]) || 'Không lưu được. Vui lòng thử lại.';
    }

    function load(modalId) {
        var p = parts(modalId);
        if (!p || state[modalId]) return;
        state[modalId] = { loading: true };
        request(p.body.dataset.docUrl, 'GET').then(function (res) {
            if (!res.ok) throw new Error('http');
            render(modalId, res.data);
        }).catch(function () {
            delete state[modalId];
            p.hint.textContent = 'Không tải được văn bản. Đóng cửa sổ và mở lại để thử lại.';
        });
    }

    window.openContractDocument = function (modalId) {
        if (typeof openModal === 'function') openModal(modalId);
        load(modalId);
        var p = parts(modalId);
        if (p && window.DocZoom) window.DocZoom.watch(p.body);
        if (p && window.DocGuard) {
            window.DocGuard.protect(modalId, function () { return isDirty(modalId); }, function () { revert(modalId); },
                { title: 'Đóng mà không lưu?', message: 'Nội dung văn bản đã sửa hoặc thông tin đã điền sẽ mất.' });
        }
    };

    function save(p, modalId, call) {
        show(p.error, false);
        p.btn.save.disabled = true;
        call.then(function (res) {
            p.btn.save.disabled = false;
            if (!res.ok) { fail(p, errorText(res)); return; }
            render(modalId, res.data);
            p.hint.textContent = 'Đã lưu.';
        }).catch(function () {
            p.btn.save.disabled = false;
            fail(p, 'Mất kết nối, chưa lưu được. Vui lòng thử lại.');
        });
    }

    document.addEventListener('click', function (event) {
        var modal = event.target.closest('[id^="contract-document-"]');
        if (!modal) return;
        var p = parts(modal.id), st = state[modal.id];
        if (!p || !st || !st.data) return;
        var t = event.target;

        if (t.closest('[data-doc-fill]')) { st.backup = p.paper.innerHTML; show(p.error, false); applyMode(modal.id, 'fill'); }
        else if (t.closest('[data-doc-customize]')) { st.backup = p.paper.innerHTML; show(p.error, false); applyMode(modal.id, 'customize'); }
        else if (t.closest('[data-doc-cancel]')) {
            if (!isDirty(modal.id) || !window.DocGuard) { revert(modal.id); return; }
            window.DocGuard.confirm({ title: 'Bỏ thay đổi?', message: 'Nội dung văn bản đã sửa hoặc thông tin đã điền sẽ mất.', confirmLabel: 'Bỏ thay đổi' })
                .then(function (ok) { if (ok) revert(modal.id); });
        }
        else if (t.closest('[data-doc-reset]')) {
            if (!window.confirm('Khôi phục văn bản theo mẫu hiện hành? Nội dung đã tuỳ chỉnh và thông tin đã điền cho hợp đồng này sẽ mất.')) return;
            save(p, modal.id, request(p.body.dataset.docResetUrl, 'POST'));
        } else if (t.closest('[data-doc-save]')) {
            if (st.mode === 'fill') {
                if (!Object.keys(st.changed).length) { applyMode(modal.id, 'view'); return; }
                save(p, modal.id, request(p.body.dataset.docFieldsUrl, 'PUT', { fields: st.changed }));
            } else {
                var clone = p.paper.cloneNode(true);
                clone.querySelectorAll('[class]').forEach(function (el) { el.removeAttribute('class'); });
                save(p, modal.id, request(p.body.dataset.docSaveUrl, 'PUT', { html: clone.innerHTML }));
            }
        }
    });

    document.addEventListener('change', function (event) {
        var box = event.target.closest('[data-doc-only-missing]');
        if (!box) return;
        var modal = box.closest('[id^="contract-document-"]'), st = state[modal.id];
        if (st) filterFields(parts(modal.id));
    });
})();
