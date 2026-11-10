/**
 * Chọn nhiều dòng & xoá hàng loạt — chỉ chạy trên trang có <x-bulk-delete module="..."> (#bulk-delete-config).
 *
 * Không cần sửa markup bảng: id của mỗi dòng lấy từ nút Xoá có sẵn trong dòng
 * (onclick="openDelete...Modal(<id>, ...)"). Dòng không có nút Xoá (VD phiếu đã duyệt) thì không chọn được.
 * Phải chạy TRƯỚC table-cards.js để cột checkbox được gắn vai trò "select" trên mobile.
 */
const DELETE_ONCLICK = /openDelete\w*Modal\(\s*(\d+)\s*[,)]/;

function init() {
    const cfgEl = document.getElementById('bulk-delete-config');
    if (!cfgEl) return;

    const bar = document.getElementById('bulkBar');
    const countEl = document.getElementById('bulkBarCount');
    const form = document.getElementById('bulkDeleteForm');
    const idsBox = form.querySelector('[data-bulk-ids]');

    // ── Tìm các dòng có thể xoá, nhóm theo bảng ─────────────────────────────
    const tables = new Map(); // table -> [{tr, id}]
    document.querySelectorAll('[onclick*="openDelete"]').forEach((btn) => {
        if (btn.closest('[id$="Modal"]')) return;
        const m = (btn.getAttribute('onclick') || '').match(DELETE_ONCLICK);
        const tr = btn.closest('tr');
        const table = tr?.closest('table');
        if (!m || !table || tr.dataset.bulkId) return;
        tr.dataset.bulkId = m[1];
        if (!tables.has(table)) tables.set(table, []);
        tables.get(table).push(tr);
    });
    if (!tables.size) return;

    const makeCheck = (label) => {
        const input = document.createElement('input');
        input.type = 'checkbox';
        input.className = 'bulk-check';
        input.setAttribute('aria-label', label);
        return input;
    };

    const allChecks = [];
    const headChecks = [];

    tables.forEach((rows, table) => {
        // Header: ô "chọn tất cả"
        Array.from(table.tHead?.rows || []).forEach((hr, i, arr) => {
            const th = document.createElement('th');
            th.className = 'bulk-cell';
            if (i === arr.length - 1) {
                const all = makeCheck('Chọn tất cả');
                all.dataset.bulkAll = '';
                th.appendChild(all);
                headChecks.push({ input: all, table });
                th.addEventListener('click', (e) => {
                    e.stopPropagation(); // không kích hoạt sắp xếp cột / handler của header
                    if (e.target === th) all.click();
                });
            }
            hr.insertBefore(th, hr.firstElementChild);
        });

        // Body: ô checkbox cho dòng xoá được, ô trống cho dòng khác; dòng "trống/colspan" thì tăng colspan
        Array.from(table.tBodies).forEach((tbody) => {
            Array.from(tbody.rows).forEach((tr) => {
                const cells = tr.cells;
                if (cells.length === 1 && cells[0].colSpan > 1) {
                    cells[0].colSpan += 1;
                    return;
                }
                const td = document.createElement('td');
                td.className = 'bulk-cell';
                if (tr.dataset.bulkId) {
                    const cb = makeCheck('Chọn dòng');
                    cb.value = tr.dataset.bulkId;
                    td.appendChild(cb);
                    allChecks.push(cb);
                    // Không để click lan lên <tr> (nhiều trang mở modal chi tiết khi bấm dòng);
                    // bấm vào vùng trống của ô cũng tính là bấm checkbox.
                    td.addEventListener('click', (e) => {
                        e.stopPropagation();
                        if (e.target === td) cb.click();
                    });
                }
                tr.insertBefore(td, tr.firstElementChild);
            });
        });
        table.classList.add('bulk-table');
    });

    // ── Trạng thái ──────────────────────────────────────────────────────────
    const selected = () => allChecks.filter((c) => c.checked);

    function sync() {
        const n = selected().length;
        allChecks.forEach((c) => c.closest('tr').classList.toggle('bulk-row-selected', c.checked));
        headChecks.forEach(({ input, table }) => {
            const inTable = allChecks.filter((c) => table.contains(c));
            const on = inTable.filter((c) => c.checked).length;
            input.checked = on > 0 && on === inTable.length;
            input.indeterminate = on > 0 && on < inTable.length;
        });
        countEl.textContent = n;
        bar.classList.toggle('is-visible', n > 0);
        bar.setAttribute('aria-hidden', n > 0 ? 'false' : 'true');
        document.body.classList.toggle('has-bulk-bar', n > 0);
    }

    // Shift + click: chọn cả dải từ ô bấm trước đó
    let lastIndex = null;
    allChecks.forEach((cb, i) => {
        cb.addEventListener('click', (e) => {
            if (e.shiftKey && lastIndex !== null && lastIndex !== i) {
                const [a, b] = [Math.min(lastIndex, i), Math.max(lastIndex, i)];
                for (let k = a; k <= b; k++) allChecks[k].checked = cb.checked;
            }
            lastIndex = i;
            sync();
        });
    });

    headChecks.forEach(({ input, table }) => {
        input.addEventListener('change', () => {
            allChecks.filter((c) => table.contains(c)).forEach((c) => { c.checked = input.checked; });
            sync();
        });
    });

    // Bấm vào vùng trống của dòng (không phải link/nút/input) cũng chọn/bỏ chọn — tiện trên mobile
    tables.forEach((rows) => rows.forEach((tr) => {
        tr.addEventListener('click', (e) => {
            if (!bar.classList.contains('is-visible')) return; // chỉ khi đang ở chế độ chọn
            if (e.target.closest('a, button, input, select, textarea, label, [onclick]')) return;
            const cb = tr.querySelector('.bulk-check');
            if (!cb) return;
            cb.checked = !cb.checked;
            lastIndex = allChecks.indexOf(cb);
            sync();
        });
    }));

    bar.querySelector('[data-bulk-clear]').addEventListener('click', () => {
        allChecks.forEach((c) => { c.checked = false; });
        lastIndex = null;
        sync();
    });

    bar.querySelector('[data-bulk-delete]').addEventListener('click', () => {
        const ids = selected().map((c) => c.value);
        if (!ids.length) return;
        idsBox.innerHTML = '';
        ids.forEach((id) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ids[]';
            input.value = id;
            idsBox.appendChild(input);
        });
        document.querySelectorAll('#bulkDeleteModal [data-bulk-count]').forEach((el) => { el.textContent = ids.length; });
        window.openModal('bulkDeleteModal');
    });

    const approveBtn = bar.querySelector('[data-bulk-approve]');
    if (approveBtn) {
        approveBtn.addEventListener('click', () => {
            const ids = selected().map((c) => c.value);
            if (!ids.length) return;
            if (!window.confirm(`Duyệt ${ids.length} phiếu đã chọn? Phiếu không ở trạng thái chờ duyệt sẽ được bỏ qua.`)) return;
            const approveForm = approveBtn.closest('form');
            const box = approveForm.querySelector('[data-bulk-approve-ids]');
            box.innerHTML = '';
            ids.forEach((id) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'ids[]';
                input.value = id;
                box.appendChild(input);
            });
            approveBtn.disabled = true;
            approveForm.submit();
        });
    }

    sync();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
