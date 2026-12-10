/*
 * Sort từng cột cho bảng KHÔNG phân trang (đủ dữ liệu ngay trên trang) — design system bảng.
 * Bảng phân trang sort phía server bằng <x-th-sort> + App\Support\TableSort, nên JS này bỏ qua:
 *   - bảng có tiêu đề <a class="th-sort-link"> (đã sort server), hoặc có/ngay cạnh thanh phân trang,
 *   - bảng [data-no-sort], bảng ma trận/lịch ([data-no-head-theme], .cov-table, .sched-compact-table),
 *   - bảng có header nhiều hàng, ít hơn 2 dòng dữ liệu.
 * Không sort cột trống, cột checkbox, cột "Thao tác". Giá trị so sánh: td[data-sort] nếu có, ngược lại chữ hiển thị
 * (nhận số kiểu 1.234.567 / 12,5% / 3 ngày, ngày dd/mm/yyyy [hh:mm]; còn lại so sánh chữ tiếng Việt, có "số tự nhiên").
 * Bấm tiêu đề: tăng dần → giảm dần → về thứ tự gốc.
 */
(function () {
    'use strict';
    var SKIP_HEAD = /^(thao tác|hành động|actions?|#|stt)$/i;
    var collator = (typeof Intl !== 'undefined' && Intl.Collator) ? new Intl.Collator('vi', { numeric: true, sensitivity: 'base' }) : null;

    function paginatedNear(table) {
        var node = table.parentElement;
        for (var i = 0; i < 5 && node && node !== document.body; i++, node = node.parentElement) {
            if (node.querySelector('nav[aria-label*="agination" i], nav[role="navigation"] a[rel="next"], nav[role="navigation"] span[aria-current="page"], .pagination')) return true;
        }
        return false;
    }

    function eligible(table) {
        if (table.hasAttribute('data-no-sort') || table.hasAttribute('data-no-head-theme') || table.hasAttribute('data-sort-ready')) return false;
        if (table.classList.contains('cov-table') || table.classList.contains('sched-compact-table')) return false;
        if (!table.tHead || table.tHead.rows.length !== 1 || !table.tBodies.length) return false;
        if (table.tHead.querySelector('a.th-sort-link')) return false;
        if (table.tBodies.length !== 1 || paginatedNear(table)) return false;
        // Chỉ bảng "phẳng": mọi dòng là dòng dữ liệu cùng số cột với header (không dòng nhóm/dòng chi tiết xen kẽ,
        // không ma trận quyền...) — sort lại sẽ làm hỏng cấu trúc những bảng kia.
        var width = 0;
        Array.prototype.forEach.call(table.tHead.rows[0].cells, function (c) { width += c.colSpan || 1; });
        var rows = Array.prototype.slice.call(table.tBodies[0].rows);
        var flat = rows.every(function (r) {
            var w = 0;
            Array.prototype.forEach.call(r.cells, function (c) { w += c.colSpan || 1; });
            return w === width && !r.hasAttribute('data-group') && !Array.prototype.some.call(r.cells, function (c) { return c.rowSpan > 1; });
        });
        return flat && rows.length >= 2;
    }

    function dataRows(table) {
        return Array.prototype.filter.call(table.tBodies[0].rows, function (r) { return !r.hasAttribute('data-no-sort'); });
    }

    function textOf(cell) {
        if (!cell) return '';
        if (cell.hasAttribute('data-sort')) return cell.getAttribute('data-sort');
        return (cell.textContent || '').replace(/\s+/g, ' ').trim();
    }

    function toNumber(text) {
        var t = text.replace(/[\s₫đ%]|vnđ|vnd/gi, '');
        if (!/^[-+]?[\d.,]+$/.test(t)) {
            var m = /^([-+]?[\d.,]+)\s*[A-Za-zÀ-ỹ]+$/.exec(text);
            if (!m) return NaN;
            t = m[1];
        }
        if (/^[-+]?\d{1,3}([.,]\d{3})+$/.test(t)) return parseFloat(t.replace(/[.,]/g, ''));
        return parseFloat(t.replace(',', '.'));
    }

    function toDate(text) {
        var m = /^(\d{1,2})\/(\d{1,2})\/(\d{4})(?:\s+(\d{1,2}):(\d{2}))?/.exec(text);
        return m ? Date.UTC(+m[3], +m[2] - 1, +m[1], +(m[4] || 0), +(m[5] || 0)) : NaN;
    }

    function compare(a, b) {
        var da = toDate(a), db = toDate(b);
        if (!isNaN(da) && !isNaN(db)) return da - db;
        var na = toNumber(a), nb = toNumber(b);
        if (!isNaN(na) && !isNaN(nb)) return na - nb;
        if (a === '' || b === '') return a === '' ? (b === '' ? 0 : 1) : -1; // ô trống luôn xuống cuối khi tăng dần
        return collator ? collator.compare(a, b) : (a < b ? -1 : a > b ? 1 : 0);
    }

    function enhance(table) {
        var body = table.tBodies[0];
        var original = dataRows(table);
        original.forEach(function (row, i) { row.__order = i; });
        var heads = Array.prototype.slice.call(table.tHead.rows[0].cells);
        heads.forEach(function (th, index) {
            var label = (th.textContent || '').replace(/\s+/g, ' ').trim();
            if (!label || SKIP_HEAD.test(label) || th.querySelector('input,button,a') || th.hasAttribute('data-no-sort')) return;
            th.setAttribute('data-sort-dir', 'none');
            th.setAttribute('tabindex', '0');
            th.setAttribute('role', 'columnheader');
            th.setAttribute('aria-sort', 'none');
            function run() {
                var current = th.getAttribute('data-sort-dir');
                var next = current === 'none' ? 'asc' : (current === 'asc' ? 'desc' : 'none');
                heads.forEach(function (h) { if (h.hasAttribute('data-sort-dir')) { h.setAttribute('data-sort-dir', 'none'); h.setAttribute('aria-sort', 'none'); } });
                th.setAttribute('data-sort-dir', next);
                th.setAttribute('aria-sort', next === 'none' ? 'none' : (next === 'asc' ? 'ascending' : 'descending'));
                var rows = dataRows(table);
                rows.sort(function (r1, r2) {
                    if (next === 'none') return r1.__order - r2.__order;
                    var c = compare(textOf(r1.cells[index]), textOf(r2.cells[index]));
                    return (next === 'desc' ? -c : c) || (r1.__order - r2.__order);
                });
                rows.forEach(function (r) { body.appendChild(r); });
            }
            th.addEventListener('click', run);
            th.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); run(); } });
        });
        table.setAttribute('data-sort-ready', '1');
    }

    function init() {
        Array.prototype.forEach.call(document.querySelectorAll('.pcrm-page-content table'), function (table) {
            if (eligible(table)) enhance(table);
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
