/*
 * Soạn văn bản hợp đồng riêng cho 1 nhân viên — dùng CHUNG thanh công cụ <x-doc.toolbar> và các mô-đun
 * ContractEditorBlocks / Table / History / Paste với trình soạn mẫu, nên mọi chức năng định dạng đều giống nhau
 * (kiểu đoạn, cỡ chữ, đậm/nghiêng/gạch chân, màu chữ, màu nền, căn lề, danh sách, bảng, hoàn tác/làm lại).
 *
 *   var editor = ContractDocEditor.attach({ page: <phần tử contenteditable>, toolbar: <[data-editor-toolbar]>, onChange: fn });
 *   editor.html()   → HTML hiện tại (máy chủ sẽ lọc lại khi lưu);   editor.destroy() → gỡ mọi sự kiện.
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory(null);
    } else {
        root.ContractDocEditor = factory(root);
    }
})(typeof self !== 'undefined' ? self : this, function (win) {
    'use strict';

    if (!win) {
        return {};
    }
    var doc = win.document;
    var History = win.ContractEditorHistory;
    var Blocks = win.ContractEditorBlocks;
    var Table = win.ContractEditorTable;
    var Paste = win.ContractEditorPaste;
    var INLINE_CMDS = ['bold', 'italic', 'underline', 'insertUnorderedList', 'insertOrderedList'];

    function attach(options) {
        var page = options.page;
        var toolbar = options.toolbar;
        var onChange = options.onChange || function () {};
        if (!page || !toolbar || !History || !Blocks || !Table || !Paste) {
            return null;
        }
        var history = History.create();
        var savedRange = null;
        var timer = null;
        var cleanups = [];
        var q = function (sel) { return toolbar.querySelector(sel); };
        var qa = function (sel) { return Array.prototype.slice.call(toolbar.querySelectorAll(sel)); };

        function on(target, type, handler, opts) {
            target.addEventListener(type, handler, opts);
            cleanups.push(function () { target.removeEventListener(type, handler, opts); });
        }

        function html() { return page.innerHTML; }

        function pageRange() {
            var selection = doc.getSelection();
            if (selection && selection.rangeCount > 0) {
                var range = selection.getRangeAt(0);
                if (page.contains(range.commonAncestorContainer)) {
                    return range;
                }
            }
            return null;
        }

        function restoreSelection() {
            var range = pageRange();
            if (range) {
                return range;
            }
            page.focus({ preventScroll: true });
            var selection = doc.getSelection();
            selection.removeAllRanges();
            if (savedRange && page.contains(savedRange.startContainer)) {
                selection.addRange(savedRange);
            } else {
                Blocks.placeCaretAtEnd(page.lastElementChild || page);
            }
            return pageRange();
        }

        function updateHistoryButtons() {
            var u = q('[data-cmd="undo"]'), r = q('[data-cmd="redo"]');
            if (u) { u.disabled = !History.canUndo(history); }
            if (r) { r.disabled = !History.canRedo(history); }
        }

        function record() {
            if (timer) { win.clearTimeout(timer); timer = null; }
            history = History.push(history, html());
            updateHistoryButtons();
        }

        function updateToolbarState() {
            var inPage = !!pageRange();
            INLINE_CMDS.forEach(function (cmd) {
                var button = q('[data-cmd="' + cmd + '"]');
                if (!button) { return; }
                var active = false;
                try { active = inPage && doc.queryCommandState(cmd); } catch (e) { active = false; }
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            var align = inPage ? Blocks.currentAlign(page) : '';
            qa('[data-cmd="align"]').forEach(function (button) {
                button.setAttribute('aria-pressed', button.getAttribute('data-arg') === align ? 'true' : 'false');
            });
            var block = q('[data-block-select]'), size = q('[data-font-size]');
            if (inPage && block) { block.value = Blocks.currentBlockTag(page); }
            if (inPage && size) { Blocks.syncSelect(size, Blocks.currentFontSize(page), function (v) { return v + ' pt'; }); }
            var family = q('[data-font-family]');
            if (inPage && family) { Blocks.syncSelect(family, Blocks.currentFontFamily(page)); }
            qa('[data-color-bar]').forEach(function (bar) {
                var prop = bar.getAttribute('data-color-bar');
                var value = inPage ? Blocks.currentColor(page, prop) : '';
                bar.style.background = value && value !== 'transparent' ? value : (prop === 'color' ? '#000000' : '#fff59d');
            });
            var tools = q('[data-table-tools]');
            if (tools) { tools.classList.toggle('hidden', !(inPage && Table.currentCell(page))); }
        }

        function changed() {
            if (timer) { win.clearTimeout(timer); }
            timer = win.setTimeout(record, 400);
            updateToolbarState();
            onChange();
        }

        function restoreHistory(next) {
            if (timer) { record(); }
            if (next === history) { return; }
            history = next;
            page.innerHTML = History.current(history);
            Blocks.ensureParagraphs(page);
            updateHistoryButtons();
            Blocks.placeCaretAtEnd(page.lastElementChild || page);
            onChange();
        }

        function undo() { if (timer) { record(); } restoreHistory(History.undo(history)); }
        function redo() { restoreHistory(History.redo(history)); }

        function runCommand(button) {
            var cmd = button.getAttribute('data-cmd');
            if (cmd === 'undo') { undo(); return; }
            if (cmd === 'redo') { redo(); return; }
            restoreSelection();
            if (INLINE_CMDS.indexOf(cmd) !== -1) {
                doc.execCommand('styleWithCSS', false, false);
                doc.execCommand(cmd, false, null);
                changed();
            } else if (cmd === 'align') {
                if (Blocks.setAlign(page, button.getAttribute('data-arg'))) { changed(); }
            } else if (cmd === 'table') {
                Table.insertTable(page, 3, 2, pageRange());
                changed();
            }
        }

        function applyColor(prop, value) {
            restoreSelection();
            if (Blocks.setColor(page, prop, value)) { changed(); }
        }

        on(toolbar, 'mousedown', function (event) {
            if (event.target.closest('button')) { event.preventDefault(); }
        });
        on(toolbar, 'click', function (event) {
            var reset = event.target.closest('[data-color-reset]');
            if (reset) {
                restoreSelection();
                var a = Blocks.setColor(page, 'color', '#000000');
                var b = Blocks.setColor(page, 'background-color', 'transparent');
                if (a || b) { changed(); }
                return;
            }
            var button = event.target.closest('button[data-cmd],button[data-table-action]');
            if (!button || button.disabled) { return; }
            if (button.hasAttribute('data-table-action')) {
                restoreSelection();
                if (Table.apply(page, button.getAttribute('data-table-action'))) { changed(); }
                return;
            }
            runCommand(button);
        });
        on(toolbar, 'input', function (event) {
            var input = event.target.closest('input[data-color]');
            if (input) { applyColor(input.getAttribute('data-color'), input.value); }
        });
        var block = q('[data-block-select]');
        if (block) {
            on(block, 'change', function () {
                restoreSelection();
                if (Blocks.setBlockType(page, block.value)) { changed(); }
            });
        }
        var size = q('[data-font-size]');
        if (size) {
            on(size, 'change', function () {
                if (!size.value) { return; }
                restoreSelection();
                if (Blocks.setFontSize(page, size.value)) { changed(); }
            });
        }

        var family = q('[data-font-family]');
        if (family) {
            on(family, 'change', function () {
                if (!family.value) { return; }
                restoreSelection();
                if (Blocks.setFontFamily(page, family.value)) { changed(); }
            });
        }

        on(page, 'input', function () {
            if (!page.firstElementChild) { Blocks.ensureParagraphs(page); }
            changed();
        });
        on(page, 'keydown', function (event) {
            var mod = event.ctrlKey || event.metaKey;
            if (!mod) { return; }
            var key = event.key.toLowerCase();
            if (key === 'z' && !event.shiftKey) { event.preventDefault(); undo(); }
            else if (key === 'y' || (key === 'z' && event.shiftKey)) { event.preventDefault(); redo(); }
            else if (key === 'b' || key === 'i' || key === 'u') {
                event.preventDefault();
                doc.execCommand('styleWithCSS', false, false);
                doc.execCommand(key === 'b' ? 'bold' : key === 'i' ? 'italic' : 'underline', false, null);
                changed();
            }
        });
        on(page, 'paste', function (event) {
            var result = Paste.handlePaste(event, null);
            if (!result || !result.html) { return; }
            var range = restoreSelection();
            var fragment = Paste.toFragment(doc, result.html);
            range.deleteContents();
            range.insertNode(fragment);
            changed();
        });
        on(doc, 'selectionchange', function () {
            var range = pageRange();
            if (range) { savedRange = range.cloneRange(); }
            updateToolbarState();
        });

        Blocks.ensureParagraphs(page);
        history = History.push(history, html());
        updateHistoryButtons();
        updateToolbarState();

        return {
            html: html,
            destroy: function () {
                if (timer) { win.clearTimeout(timer); }
                cleanups.forEach(function (fn) { fn(); });
                cleanups = [];
            }
        };
    }

    return { attach: attach };
});
