// Shared modal layout, including legacy dialogs opened directly with classList.
// Portals keep dialogs outside transformed/blurred main-content stacking contexts.
const selector = '[id].fixed.inset-0, [id].modal-overlay';
const ignored = /^(?:mobile-panel-overlay|.*(?:splash|loader|loading).*)$/i;
const controls = 'input:not([type="hidden"]):not([type="submit"]), select, textarea, [contenteditable="true"]';

function elements(node) {
    return Array.from(node.children).filter(child => !['SCRIPT', 'STYLE', 'TEMPLATE'].includes(child.tagName));
}

function closeDialog(modal) {
    if (modal.id === 'pcrm-alert-overlay' && typeof window.pcrmAlertClose === 'function') window.pcrmAlertClose();
    else if (typeof window.closeModal === 'function') window.closeModal(modal.id);
    else modal.classList.add('hidden');
}

function actionRow(node) {
    return node.matches('button, input[type="submit"]') ||
        (!node.matches('form') && !node.querySelector(controls) && !!node.querySelector('button, input[type="submit"]'));
}

export function normalizeModal(modal) {
    if (!modal || ignored.test(modal.id) || modal.dataset.pcrmModal === 'ready') return;
    const panel = elements(modal).find(child => child.matches('form, .pcrm-dialog, .modal-content, .pcrm-modal-panel') || child.querySelector('form, h1, h2, h3, [data-modal-title], img, video, iframe, button'));
    if (!panel) return;
    const layer = Math.max(1000, Number.parseInt(getComputedStyle(modal).zIndex, 10) || 0);
    modal.dataset.pcrmModal = 'ready';
    modal.style.setProperty('--pcrm-modal-z', String(layer));
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    // The shared alert already has a complete layout (stripe, title, button and timer).
    // Keep it intact while still applying the portal, stacking and focus handling.
    if (modal.id === 'pcrm-alert-overlay') {
        modal.setAttribute('aria-labelledby', 'pcrm-alert-title');
        modal.setAttribute('aria-describedby', 'pcrm-alert-message');
        if (modal.parentElement !== document.body) document.body.append(modal);
        return;
    }
    panel.classList.add('pcrm-modal-panel');

    let header = elements(panel).find(child => child.matches('[data-modal-header], .pcrm-dialog-head, .modal-header, .pcrm-modal-header'));
    if (!header) {
        header = elements(panel).slice(0, 2).find(child => !child.matches('form') && child.children.length <= 3 &&
            (child.classList.contains('flex') || child.querySelector('button')) &&
            !child.querySelector(controls) && child.querySelector('h1, h2, h3, [data-modal-title]'));
    }
    if (!header) {
        header = document.createElement('header');
        const heading = panel.querySelector('h1, h2, h3, [data-modal-title]');
        if (heading) header.append(heading);
        else {
            const title = document.createElement('h2');
            title.textContent = modal.getAttribute('aria-label') || 'Thông tin';
            header.append(title);
        }
        panel.prepend(header);
    }
    header.classList.add('pcrm-modal-header');
    header.dataset.modalHeader = '';
    const heading = header.querySelector('h1, h2, h3, [data-modal-title]');
    if (heading) {
        heading.id ||= modal.id + '-dialog-title';
        modal.setAttribute('aria-labelledby', heading.id);
    }
    if (!header.querySelector('button')) {
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'btn-ghost';
        close.textContent = 'Đóng';
        close.setAttribute('aria-label', 'Đóng hộp thoại');
        close.addEventListener('click', () => closeDialog(modal));
        header.append(close);
    }

    const form = panel.matches('form') ? panel : elements(panel).find(child => child.matches('form'));
    const host = form || panel;
    if (form) form.classList.add('pcrm-modal-form');
    let footer = elements(host).find(child => child.matches('[data-modal-footer], .pcrm-dialog-foot, .modal-footer, .pcrm-modal-footer'));
    if (!footer) footer = elements(host).reverse().find(child => child !== header && actionRow(child));
    if (footer?.matches('button, input[type="submit"]')) {
        const button = footer;
        footer = document.createElement('footer');
        const trailing = [];
        let previous = button;
        while (previous && previous.matches('button, input[type="submit"]')) {
            trailing.unshift(previous);
            previous = previous.previousElementSibling;
        }
        trailing.forEach(child => footer.append(child));
        host.append(footer);
    }
    if (!footer) {
        footer = document.createElement('footer');
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'btn-secondary';
        close.textContent = 'Đóng';
        close.addEventListener('click', () => closeDialog(modal));
        footer.append(close);
        host.append(footer);
    }
    footer.classList.add('pcrm-modal-footer');
    footer.dataset.modalFooter = '';

    let body = elements(host).find(child => child.matches('[data-modal-body], .pcrm-dialog-body, .modal-body, .pcrm-modal-body'));
    if (!body) {
        body = document.createElement('div');
        Array.from(host.childNodes).forEach(child => {
            if (child === header || child === footer) return;
            if (child.nodeType === 1 && child.matches('input[type="hidden"], script, style')) return;
            body.append(child);
        });
        host.insertBefore(body, footer);
    }
    body.classList.add('pcrm-modal-body');
    body.dataset.modalBody = '';
    if (form && header.parentElement === form && form !== panel) panel.prepend(header);
    if (modal.parentElement !== document.body) document.body.append(modal);
}

function visible(modal) {
    return !modal.classList.contains('hidden') && getComputedStyle(modal).display !== 'none';
}

function updateScrollLock() {
    document.documentElement.classList.toggle('pcrm-modal-open', Array.from(document.querySelectorAll('[data-pcrm-modal]')).some(visible));
}

if (typeof document !== 'undefined') {
    window.preparePcrmModal = function (modal) {
        normalizeModal(modal);
        // Last opened dialog goes above other dialogs on the same layer.
        if (modal?.dataset.pcrmModal) document.body.append(modal);
    };
    function initialize() {
        document.querySelectorAll(selector).forEach(normalizeModal);
        updateScrollLock();
        const observer = new MutationObserver(records => {
            let changed = false;
            for (const record of records) {
                if (record.type === 'attributes' && record.target.matches(selector)) {
                    normalizeModal(record.target);
                    if (record.target.dataset.pcrmModal && visible(record.target)) document.body.append(record.target);
                    changed = true;
                } else if (record.type === 'childList') {
                    record.addedNodes.forEach(node => {
                        if (node.nodeType !== 1) return;
                        if (node.matches(selector) && !node.dataset.pcrmModal) normalizeModal(node);
                        node.querySelectorAll(selector).forEach(normalizeModal);
                    });
                }
            }
            if (changed) updateScrollLock();
        });
        observer.observe(document.body, {subtree: true, childList: true, attributes: true, attributeFilter: ['class']});
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
    else initialize();

    document.addEventListener('keydown', event => {
        if (event.key !== 'Tab') return;
        const open = Array.from(document.querySelectorAll('[data-pcrm-modal]')).filter(visible)
            .sort((a, b) => Number(getComputedStyle(a).zIndex) - Number(getComputedStyle(b).zIndex));
        const modal = open.at(-1);
        if (!modal) return;
        const focusable = Array.from(modal.querySelectorAll('button:not([disabled]), a[href], input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex="0"]'))
            .filter(node => node.getClientRects().length);
        const first = focusable[0];
        const last = focusable.at(-1);
        if (!first) return;
        if (event.shiftKey && (document.activeElement === first || !modal.contains(document.activeElement))) {
            event.preventDefault(); last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || !modal.contains(document.activeElement))) {
            event.preventDefault(); first.focus();
        }
    });
}
