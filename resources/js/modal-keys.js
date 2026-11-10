/**
 * Phím tắt cho mọi modal trong app (desktop & mobile):
 *   Esc   → đóng modal đang mở trên cùng.
 *   Enter → bấm nút xác nhận của modal đó.
 *
 * "Modal" = phần tử có id, class `fixed` + `inset-0`, đang hiển thị (không `hidden`) — đúng mẫu
 * modal của dự án (CLAUDE.md), kể cả modal mở bằng classList chứ không qua openModal().
 *
 * Nút xác nhận: [data-modal-confirm] nếu có; ngược lại là nút submit cuối cùng đang hiện; ngược lại
 * là nút .btn-danger / .btn-primary cuối cùng. Nút gọi closeModal / "Huỷ" không bao giờ được chọn.
 *
 * Enter KHÔNG bị chặn khi người dùng đang ở:
 *   - textarea / contenteditable (Enter = xuống dòng),
 *   - select, combobox đang mở gợi ý,
 *   - một nút/link (Enter = bấm chính nút đó),
 *   - ô input nằm trong form (trình duyệt tự submit form đó).
 *
 * Khi mở modal xác nhận không có ô nhập liệu, focus được đặt vào nút xác nhận (thay vì nút "Huỷ"
 * đầu tiên) để Enter luôn là xác nhận.
 */

const MODAL_SELECTOR = '[id].fixed.inset-0';

function isShown(el) {
    if (el.classList.contains('hidden')) return false;
    const cs = getComputedStyle(el);
    return cs.display !== 'none' && cs.visibility !== 'hidden';
}

function topModal() {
    const open = Array.from(document.querySelectorAll(MODAL_SELECTOR)).filter(isShown);
    if (!open.length) return null;
    // Trên cùng = z-index cao nhất; bằng nhau thì phần tử sau trong DOM
    return open.reduce((top, el) => {
        const z = parseInt(getComputedStyle(el).zIndex, 10) || 0;
        const zt = parseInt(getComputedStyle(top).zIndex, 10) || 0;
        return z >= zt ? el : top;
    });
}

function isCancel(btn) {
    const onclick = btn.getAttribute('onclick') || '';
    const text = btn.textContent.trim().toLowerCase();
    return /closeModal|pcrmAlertClose|\.add\(\s*['"]hidden/.test(onclick)
        || btn.hasAttribute('data-modal-cancel')
        || ['huỷ', 'hủy', 'đóng', 'cancel', 'bỏ qua'].includes(text);
}

function visible(el) {
    return !el.disabled && el.offsetParent !== null;
}

function confirmButton(modal) {
    const explicit = Array.from(modal.querySelectorAll('[data-modal-confirm]')).filter(visible);
    if (explicit.length) return explicit[explicit.length - 1];

    const submits = Array.from(modal.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]'))
        .filter((b) => visible(b) && b.form && !isCancel(b));
    if (submits.length) return submits[submits.length - 1];

    const primaries = Array.from(modal.querySelectorAll('.btn-danger, .btn-primary'))
        .filter((b) => visible(b) && !isCancel(b));
    return primaries.length ? primaries[primaries.length - 1] : null;
}

function closeTop(modal) {
    if (modal.id === 'pcrm-alert-overlay' && typeof window.pcrmAlertClose === 'function') {
        window.pcrmAlertClose();
    } else if (typeof window.closeModal === 'function') {
        window.closeModal(modal.id);
    } else {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
}

document.addEventListener('keydown', (e) => {
    if (e.defaultPrevented || e.isComposing || e.altKey || e.ctrlKey || e.metaKey) return;
    if (e.key !== 'Escape' && e.key !== 'Enter') return;

    const modal = topModal();
    if (!modal) return;

    if (e.key === 'Escape') {
        if (modal.hasAttribute('data-no-esc')) return;
        e.preventDefault();
        closeTop(modal);
        return;
    }

    // Enter
    if (e.shiftKey) return;
    const t = e.target;
    if (t.closest?.('textarea, select, [contenteditable=""], [contenteditable="true"], button, a[href], [role="option"], [role="listbox"]')) return;
    if (t.getAttribute?.('aria-expanded') === 'true') return; // combobox đang mở gợi ý
    if (t.matches?.('input') && t.form && modal.contains(t.form)) return; // trình duyệt tự submit form

    const btn = confirmButton(modal);
    if (!btn) return;
    e.preventDefault();
    btn.click();
}, true);

// Modal xác nhận (không có ô nhập liệu): đưa focus vào nút xác nhận để Enter = xác nhận
function focusConfirm(id) {
    const modal = document.getElementById(id);
    if (!modal || !isShown(modal)) return;
    if (modal.querySelector('input:not([type=hidden]):not([type=radio]):not([type=checkbox]):not([disabled]), select, textarea')) return;
    const btn = confirmButton(modal);
    if (btn) btn.focus({ preventScroll: true });
}

function wrapOpenModal() {
    const original = window.openModal;
    if (typeof original !== 'function' || original.__modalKeys) return;
    const wrapped = function (id, ...rest) {
        const result = original.call(this, id, ...rest);
        focusConfirm(id);
        return result;
    };
    wrapped.__modalKeys = true;
    window.openModal = wrapped;
}

wrapOpenModal();
document.addEventListener('DOMContentLoaded', wrapOpenModal);
