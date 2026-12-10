/*
 * Chặn mất dữ liệu khi đóng/huỷ các màn hình soạn văn bản (trình soạn mẫu, văn bản hợp đồng).
 *   DocGuard.confirm({title, message, confirmLabel, cancelLabel}) → Promise<boolean>  (true = đồng ý bỏ thay đổi)
 *   DocGuard.protect(modalId, isDirty, onDiscard)  → closeModal(modalId) hỏi xác nhận nếu isDirty(); đồng ý thì gọi onDiscard() rồi đóng.
 * Hộp thoại dựng một lần, dùng chung (cùng kiểu modal của hệ thống): Esc / "Đóng" / "Hủy" = ở lại soạn tiếp.
 */
(function (root, factory) {
    var api = factory(root);
    if (typeof module === 'object' && module.exports) {
        module.exports = api;
    } else {
        root.DocGuard = api;
    }
})(typeof self !== 'undefined' ? self : this, function (win) {
    'use strict';

    var dialog = null;
    var guards = {};
    var wrapped = false;
    var original = null;
    var bypass = {};

    function el(doc, tag, className, text) {
        var node = doc.createElement(tag);
        if (className) { node.className = className; }
        if (text) { node.textContent = text; }
        return node;
    }

    function build(doc) {
        var overlay = el(doc, 'div', 'hidden fixed inset-0 items-center justify-center p-3');
        // Lớp phủ dùng style inline (không phụ thuộc class Tailwind được quét) để luôn nằm trên mọi modal soạn thảo.
        overlay.style.zIndex = '2000';
        overlay.style.background = 'rgb(0 0 0 / 0.5)';
        overlay.setAttribute('role', 'alertdialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-labelledby', 'doc-guard-title');
        overlay.setAttribute('aria-describedby', 'doc-guard-message');
        var panel = el(doc, 'div', 'w-full rounded-2xl bg-white p-6 text-slate-800 shadow-xl dark:bg-slate-800 dark:text-slate-100');
        panel.style.maxWidth = '28rem';
        var head = el(doc, 'div', 'flex items-start justify-between gap-4');
        var title = el(doc, 'h2', 'text-lg font-bold', '');
        title.id = 'doc-guard-title';
        var close = el(doc, 'button', 'btn-secondary btn-sm', 'Đóng');
        close.type = 'button';
        head.appendChild(title);
        head.appendChild(close);
        var message = el(doc, 'p', 'mt-4 text-sm text-slate-600 dark:text-slate-300', '');
        message.id = 'doc-guard-message';
        var actions = el(doc, 'div', 'mt-6 flex justify-end gap-3');
        var cancel = el(doc, 'button', 'btn-secondary', 'Hủy');
        cancel.type = 'button';
        var ok = el(doc, 'button', 'btn-primary', 'Đóng, không lưu');
        ok.type = 'button';
        actions.appendChild(cancel);
        actions.appendChild(ok);
        panel.appendChild(head);
        panel.appendChild(message);
        panel.appendChild(actions);
        overlay.appendChild(panel);
        doc.body.appendChild(overlay);
        return { overlay: overlay, title: title, message: message, close: close, cancel: cancel, ok: ok };
    }

    function confirmDiscard(options) {
        var opts = options || {};
        var doc = win.document;
        if (!doc || !doc.body) {
            return Promise.resolve(true);
        }
        if (!dialog || !doc.body.contains(dialog.overlay)) {
            dialog = build(doc);
        }
        var d = dialog;
        d.title.textContent = opts.title || 'Đóng mà không lưu?';
        d.message.textContent = opts.message || 'Nội dung đã sửa sẽ mất.';
        d.ok.textContent = opts.confirmLabel || 'Đóng, không lưu';
        d.cancel.textContent = opts.cancelLabel || 'Hủy';
        var previous = doc.activeElement;

        return new Promise(function (resolve) {
            function finish(result) {
                d.overlay.classList.add('hidden');
                d.overlay.classList.remove('flex');
                d.ok.removeEventListener('click', onOk);
                d.cancel.removeEventListener('click', onCancel);
                d.close.removeEventListener('click', onCancel);
                d.overlay.removeEventListener('mousedown', onBackdrop);
                win.removeEventListener('keydown', onKey, true);
                if (previous && typeof previous.focus === 'function' && doc.contains(previous)) {
                    previous.focus({ preventScroll: true });
                }
                resolve(result);
            }
            function onOk() { finish(true); }
            function onCancel() { finish(false); }
            function onBackdrop(event) { if (event.target === d.overlay) { finish(false); } }
            function onKey(event) {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    finish(false);
                } else if (event.key === 'Tab') {
                    var items = [d.close, d.cancel, d.ok];
                    var i = items.indexOf(doc.activeElement);
                    event.preventDefault();
                    items[(i + (event.shiftKey ? items.length - 1 : 1)) % items.length].focus();
                }
            }
            d.ok.addEventListener('click', onOk);
            d.cancel.addEventListener('click', onCancel);
            d.close.addEventListener('click', onCancel);
            d.overlay.addEventListener('mousedown', onBackdrop);
            win.addEventListener('keydown', onKey, true);
            d.overlay.classList.remove('hidden');
            d.overlay.classList.add('flex');
            d.cancel.focus(); // mặc định ở lại: bấm Enter nhầm không làm mất dữ liệu
        });
    }

    function wrapCloseModal() {
        if (wrapped || typeof win.closeModal !== 'function') {
            return;
        }
        wrapped = true;
        original = win.closeModal;
        win.closeModal = function (id) {
            var guard = guards[id];
            if (!guard || bypass[id] || !guard.isDirty()) {
                return original.apply(this, arguments);
            }
            var self = this, args = arguments;
            confirmDiscard(guard.options).then(function (ok) {
                if (!ok) { return; }
                if (guard.onDiscard) { guard.onDiscard(); }
                original.apply(self, args);
            });
        };
    }

    /** Đăng ký bảo vệ cho modal; gọi lại cho cùng modalId thì cập nhật. */
    function protect(modalId, isDirty, onDiscard, options) {
        guards[modalId] = { isDirty: isDirty, onDiscard: onDiscard, options: options || {} };
        wrapCloseModal();
    }

    if (win && win.addEventListener) {
        win.addEventListener('beforeunload', function (event) {
            var dirty = Object.keys(guards).some(function (id) {
                var node = win.document && win.document.getElementById(id);
                return node && !node.classList.contains('hidden') && guards[id].isDirty();
            });
            if (dirty) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
    }

    function has(modalId) {
        return Object.prototype.hasOwnProperty.call(guards, modalId);
    }

    return { confirm: confirmDiscard, protect: protect, has: has };
});
