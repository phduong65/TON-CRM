/*
 * Hỏi xác nhận trước khi đóng modal thêm/sửa khi người dùng ĐÃ nhập/sửa dữ liệu (dùng chung hộp thoại DocGuard).
 *
 * Chỉ chặn thao tác ĐÓNG DO NGƯỜI DÙNG: nút chỉ gọi closeModal('id') (X, Hủy, Đóng), nút [data-modal-cancel],
 * bấm nền tối, phím Esc. Các lời gọi closeModal() từ mã (sau khi lưu, chuyển modal...) không bị hỏi.
 *
 * "Đã sửa" = người dùng thao tác trong modal rồi một ô nhập (input/textarea/select) phát input/change.
 * Cờ được xoá khi modal mở lại, khi form gửi đi, hoặc khi đồng ý đóng. Bỏ qua:
 *   - modal có [data-no-dirty-guard] hoặc đã tự đăng ký bằng DocGuard.protect (trình soạn văn bản),
 *   - form method GET (ô lọc/tìm kiếm), form [data-no-dirty-guard], ô type hidden/button/submit/checkbox của bộ lọc.
 */
(function () {
    'use strict';
    var MODAL = '[id].fixed.inset-0';
    var dirty = {};
    var lastTouch = {};
    var busy = false;

    function modalOf(node) {
        return node && node.closest ? node.closest(MODAL) : null;
    }

    function exempt(modal) {
        return !modal || modal.hasAttribute('data-no-dirty-guard') || (window.DocGuard && window.DocGuard.has && window.DocGuard.has(modal.id));
    }

    function isShown(modal) {
        return !modal.classList.contains('hidden');
    }

    function trackable(target) {
        if (!target || !/^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName)) return false;
        if (/^(hidden|button|submit|reset|file)$/.test(target.type || '')) return false;
        if (target.hasAttribute('data-no-dirty-guard') || target.closest('[data-no-dirty-guard]')) return false;
        var form = target.form;
        if (form && (form.method || '').toLowerCase() === 'get') return false;
        return true;
    }

    // Người dùng thật vừa thao tác trong modal (một số ô như TomSelect phát change bằng mã ngay sau thao tác đó).
    ['pointerdown', 'keydown'].forEach(function (type) {
        document.addEventListener(type, function (event) {
            if (!event.isTrusted) return;
            var modal = modalOf(event.target);
            if (modal) lastTouch[modal.id] = Date.now();
        }, true);
    });

    ['input', 'change'].forEach(function (type) {
        document.addEventListener(type, function (event) {
            var modal = modalOf(event.target);
            if (!modal || exempt(modal) || !trackable(event.target)) return;
            if (event.isTrusted || Date.now() - (lastTouch[modal.id] || 0) < 1500) dirty[modal.id] = true;
        }, true);
    });

    document.addEventListener('submit', function (event) {
        var modal = modalOf(event.target);
        if (modal) dirty[modal.id] = false;
    }, true);

    // Mở lại modal (openModal) = bắt đầu phiên nhập mới.
    function wrapOpen() {
        if (typeof window.openModal !== 'function' || window.openModal.__dirtyGuard) return;
        var original = window.openModal;
        var wrapped = function (id) {
            dirty[id] = false;
            return original.apply(this, arguments);
        };
        wrapped.__dirtyGuard = true;
        window.openModal = wrapped;
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', wrapOpen);
    else wrapOpen();

    function needsConfirm(modal) {
        return !busy && modal && !exempt(modal) && isShown(modal) && dirty[modal.id] === true && window.DocGuard;
    }

    function ask(modal) {
        busy = true;
        window.DocGuard.confirm({ title: 'Đóng mà không lưu?', message: 'Thông tin đã nhập sẽ mất.' }).then(function (ok) {
            busy = false;
            if (!ok) return;
            dirty[modal.id] = false;
            // Bỏ thay đổi thật sự: đưa form về giá trị ban đầu để mở lại không còn dữ liệu đã nhập dở.
            Array.prototype.forEach.call(modal.querySelectorAll('form'), function (form) {
                if ((form.method || '').toLowerCase() !== 'get') form.reset();
            });
            if (typeof window.closeModal === 'function') window.closeModal(modal.id);
        });
    }

    var PURE_CLOSE = /^\s*closeModal\(\s*['"][^'"]+['"]\s*\)\s*;?\s*$/;

    function isCloseControl(el) {
        if (!el) return false;
        return PURE_CLOSE.test(el.getAttribute('onclick') || '') || el.hasAttribute('data-modal-cancel');
    }

    document.addEventListener('click', function (event) {
        var target = event.target;
        var modal = modalOf(target);
        if (!modal) return;
        var control = target.closest('[onclick],[data-modal-cancel]');
        var backdrop = target === modal && PURE_CLOSE.test((modal.getAttribute('onclick') || '').replace(/^if\s*\(event\.target\s*===\s*this\)\s*/, ''));
        if (!(control && modal.contains(control) && isCloseControl(control)) && !backdrop) return;
        if (!needsConfirm(modal)) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        ask(modal);
    }, true);

    window.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || busy) return;
        var open = Array.prototype.slice.call(document.querySelectorAll(MODAL)).filter(function (m) { return isShown(m) && needsConfirm(m); });
        if (!open.length) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        ask(open[open.length - 1]);
    }, true);

    window.addEventListener('beforeunload', function (event) {
        var any = Object.keys(dirty).some(function (id) {
            var m = document.getElementById(id);
            return dirty[id] && m && isShown(m) && !exempt(m);
        });
        if (any) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
})();
