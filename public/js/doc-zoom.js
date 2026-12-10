/*
 * Thu phóng trang A4 dùng chung cho mọi nơi xem/soạn văn bản (Vanilla JS, không framework).
 * Cấu trúc: phần tử [data-doczoom] bao quanh cả thanh công cụ lẫn khung cuộn [data-doczoom-stage] chứa trang [data-doczoom-paper].
 * Nút: [data-doczoom-act="out|in|fit|100"], nhãn: [data-doczoom-label]. Ctrl + lăn chuột trên khung = thu phóng.
 * Có thể có nhiều trang [data-doczoom-paper] trong cùng khung (vd. mỗi phiếu lương một trang): mức thu phóng áp cho tất cả.
 * Giấy không phải A4: đặt data-doczoom-paper-px="576" (chiều rộng giấy, px) trên phần tử [data-doczoom].
 * Mặc định tự vừa chiều rộng khung (và vừa lại khi khung đổi cỡ) cho tới khi người dùng chỉnh tay; "Vừa khung" bật lại chế độ tự vừa.
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.DocZoom = factory();
    }
})(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    var PAPER_PX = 793.7; // 21cm ở 96dpi
    var MIN = 0.4;
    var FIT_FLOOR = 0.6;
    var MAX = 2;

    function clamp(value) {
        return Math.max(MIN, Math.min(MAX, Math.round(value * 100) / 100));
    }

    /** Mức vừa chiều rộng: làm tròn xuống bội của 5%, tối đa 125%, null nếu khung chưa hiển thị. */
    function fitZoom(stageWidth, paperPx) {
        var inner = stageWidth - 32;
        var width = paperPx > 0 ? paperPx : PAPER_PX;
        return inner > 0 ? Math.min(1.25, Math.max(MIN, Math.floor((inner / width) * 20) / 20)) : null;
    }

    var api = { PAPER_PX: PAPER_PX, MIN: MIN, MAX: MAX, clamp: clamp, fitZoom: fitZoom };
    if (typeof document === 'undefined') {
        return api;
    }

    var states = new WeakMap();

    function stateOf(root) {
        var st = states.get(root);
        if (!st) {
            st = { zoom: 1, auto: true, observed: false };
            states.set(root, st);
        }
        return st;
    }

    function parts(root) {
        return { stage: root.querySelector('[data-doczoom-stage]'), papers: Array.prototype.slice.call(root.querySelectorAll('[data-doczoom-paper]')), label: root.querySelector('[data-doczoom-label]') };
    }

    function paperPx(root) {
        var value = parseFloat(root.getAttribute('data-doczoom-paper-px'));
        return value > 0 ? value : PAPER_PX;
    }

    function set(root, value, manual) {
        var st = stateOf(root), p = parts(root);
        if (!p.papers.length) { return; }
        st.zoom = clamp(value);
        if (manual) { st.auto = false; }
        p.papers.forEach(function (paper) { paper.style.zoom = String(st.zoom); });
        if (p.label) { p.label.textContent = Math.round(st.zoom * 100) + '%'; }
    }

    function refit(root) {
        var st = stateOf(root), p = parts(root);
        if (!st.auto || !p.stage) { return; }
        var z = fitZoom(p.stage.clientWidth, paperPx(root));
        /* Khung hẹp (điện thoại): không thu nhỏ quá 60% để chữ còn đọc được; phần dư cuộn ngang trong khung. */
        if (z) { set(root, Math.max(z, FIT_FLOOR), false); }
    }

    /** Gắn bộ quan sát cỡ khung (một lần/khung) để tự vừa lại khi mở modal hoặc đổi bố cục. */
    function watch(root) {
        var st = stateOf(root), p = parts(root);
        if (st.observed || !p.stage || !window.ResizeObserver) { return; }
        st.observed = true;
        new ResizeObserver(function () { refit(root); }).observe(p.stage);
    }

    function init() {
        document.querySelectorAll('[data-doczoom]').forEach(watch);
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-doczoom-act]');
        var root = button && button.closest('[data-doczoom]');
        if (!root) { return; }
        var st = stateOf(root), act = button.getAttribute('data-doczoom-act');
        watch(root);
        if (act === 'fit') { st.auto = true; refit(root); }
        else if (act === '100') { set(root, 1, true); }
        else { set(root, st.zoom + (act === 'in' ? 0.1 : -0.1), true); }
    });

    document.addEventListener('wheel', function (event) {
        if (!event.ctrlKey) { return; }
        var stage = event.target.closest && event.target.closest('[data-doczoom-stage]');
        var root = stage && stage.closest('[data-doczoom]');
        if (!root) { return; }
        event.preventDefault();
        set(root, stateOf(root).zoom + (event.deltaY < 0 ? 0.05 : -0.05), true);
    }, { passive: false });

    api.refit = refit;
    api.watch = watch;
    api.init = init;
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }

    return api;
});
