// Dropdowns for native selects. The original control remains the source of truth
// for form submission, validation and existing change handlers.
(() => {
    const managed = new WeakMap();
    const skip = 'select[data-combobox], select[data-assignment-select], select[data-audience-select], select[data-violation-dropdown], select[data-reward-type-dropdown], select[data-reward-category-dropdown], select[data-regulation-dropdown], select.ts-hidden-accessible, select.combobox-native, select[data-native-select], select[data-editor-teams], select[data-editor-positions]';
    const ownedIds = new Set(['createLeaveShiftSelect', 'createLeaveCustomShiftSelect', 'srLeaveShiftSelect', 'srLeaveCustomShiftSelect', 'deleteSchedEmployeeSelect', 'deleteSchedTeamSelect', 'bulkAssignEmployeeSelect', 'bulkAssignShiftSelect']);
    let active = null;
    let serial = 0;
    const close = (restoreFocus = false) => {
        if (!active) return;
        const state = active;
        active = null;
        state.menu.hidden = true;
        state.trigger.setAttribute('aria-expanded', 'false');
        if (restoreFocus) state.trigger.focus();
    };
    function position(state) {
        const rect = state.trigger.getBoundingClientRect();
        const menu = state.menu;
        menu.style.width = Math.max(rect.width, 192) + 'px';
        menu.style.maxWidth = Math.max(120, window.innerWidth - 16) + 'px';
        menu.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - menu.offsetWidth - 8)) + 'px';
        const below = window.innerHeight - rect.bottom;
        const above = rect.top;
        const upward = below < 180 && above > below;
        menu.style.maxHeight = Math.max(80, Math.min(256, (upward ? above : below) - 12)) + 'px';
        menu.style.top = upward ? Math.max(8, rect.top - menu.offsetHeight - 6) + 'px' : rect.bottom + 6 + 'px';
    }
    function updateLabel(state) {
        const select = state.select;
        const choices = Array.from(select.selectedOptions).map(option => option.textContent.trim());
        state.label.textContent = choices.length ? choices.join(', ') : (select.dataset.placeholder || 'Chọn');
        state.trigger.disabled = select.disabled;
        state.trigger.setAttribute('aria-required', String(select.required));
        state.trigger.title = state.label.textContent;
        if (state.labelText) state.trigger.setAttribute('aria-label', state.labelText + ': ' + state.label.textContent);
    }
    function render(state) {
        const select = state.select;
        state.menu.replaceChildren();
        Array.from(select.options).forEach(option => {
            if (option.hidden || option.parentElement?.hidden) return;
            const item = document.createElement('button');
            item.type = 'button';
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', String(option.selected));
            item.disabled = option.disabled || Boolean(option.parentElement?.disabled);
            item.className = 'pcrm-select-option' + (option.selected ? ' is-selected' : '');
            const label = document.createElement('span');
            label.textContent = option.textContent.trim();
            item.append(label);
            if (option.selected) {
                const icon = document.createElement('i');
                icon.className = 'bi bi-check-lg';
                icon.setAttribute('aria-hidden', 'true');
                item.append(icon);
            }
            item.addEventListener('click', () => {
                if (select.multiple) option.selected = !option.selected;
                else select.value = option.value;
                select.dispatchEvent(new Event('input', { bubbles: true }));
                select.dispatchEvent(new Event('change', { bubbles: true }));
                updateLabel(state);
                if (select.multiple) { render(state); position(state); }
                else close(true);
            });
            state.menu.append(item);
        });
        if (!state.menu.children.length) {
            const empty = document.createElement('div');
            empty.className = 'pcrm-select-empty';
            empty.textContent = 'Không có lựa chọn';
            state.menu.append(empty);
        }
    }
    function open(state) {
        if (state.select.disabled) return;
        if (active === state) { close(); return; }
        close();
        updateLabel(state); render(state);
        active = state;
        state.menu.hidden = false;
        state.trigger.setAttribute('aria-expanded', 'true');
        position(state);
    }
    function enhance(select) {
        if (managed.has(select) || select.matches(skip) || ownedIds.has(select.id) || select.hidden || select.classList.contains('hidden') || select.classList.contains('sr-only') || select.classList.contains('ce-select') || select.closest('.ts-wrapper, .combobox-wrapper') || select.size > 1 && !select.multiple) return;
        const wrapper = document.createElement('span');
        wrapper.className = 'pcrm-select-wrapper';
        select.before(wrapper);
        wrapper.append(select);
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'form-input pcrm-select-trigger';
        trigger.id = (select.id || 'pcrm-select-' + (++serial)) + '-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        const label = document.createElement('span');
        label.className = 'pcrm-select-label';
        const icon = document.createElement('i');
        icon.className = 'bi bi-chevron-down';
        icon.setAttribute('aria-hidden', 'true');
        trigger.append(label, icon);
        const associated = select.labels?.[0];
        const labelText = associated?.textContent?.trim() || select.getAttribute('aria-label') || select.getAttribute('title');
        if (labelText) trigger.setAttribute('aria-label', labelText);
        if (associated && associated.htmlFor === select.id) associated.htmlFor = trigger.id;
        const menu = document.createElement('div');
        menu.className = 'pcrm-select-menu';
        menu.id = trigger.id + '-options';
        menu.setAttribute('role', 'listbox');
        menu.setAttribute('aria-label', labelText || 'Lựa chọn');
        if (select.multiple) menu.setAttribute('aria-multiselectable', 'true');
        menu.hidden = true;
        trigger.setAttribute('aria-controls', menu.id);
        select.classList.add('pcrm-select-native');
        select.setAttribute('aria-hidden', 'true');
        select.tabIndex = -1;
        wrapper.append(trigger);
        document.body.append(menu);
        const state = { select, trigger, label, menu, labelText };
        managed.set(select, state);
        trigger.addEventListener('click', () => open(state));
        trigger.addEventListener('keydown', event => {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault(); if (active !== state) open(state);
                state.menu.querySelector('[role="option"]:not(:disabled)')?.focus();
            }
        });
        menu.addEventListener('keydown', event => {
            const items = Array.from(menu.querySelectorAll('[role="option"]:not(:disabled)'));
            if (event.key === 'Escape') { event.preventDefault(); close(true); }
            else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                const current = items.indexOf(document.activeElement);
                items[(current + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length]?.focus();
            } else if (event.key === 'Tab') close();
        });
        select.addEventListener('change', () => updateLabel(state));
        select.addEventListener('invalid', event => { event.preventDefault(); open(state); trigger.focus(); });
        select.form?.addEventListener('reset', () => setTimeout(() => updateLabel(state), 0));
        new MutationObserver(() => { updateLabel(state); if (active === state) { render(state); position(state); } }).observe(select, { childList: true, subtree: true, attributes: true, characterData: true });
        updateLabel(state);
    }
    function scan(root) {
        if (root instanceof HTMLSelectElement) enhance(root);
        root.querySelectorAll?.('select').forEach(enhance);
    }
    function init() {
        scan(document);
        new MutationObserver(records => records.forEach(record => record.addedNodes.forEach(node => { if (node.nodeType === 1 && !node.classList?.contains('pcrm-select-menu')) scan(node); }))).observe(document.body, { childList: true, subtree: true });
        document.addEventListener('click', event => {
            if (active && !active.menu.contains(event.target) && !active.trigger.contains(event.target)) close();
            // Many existing edit modals assign select.value programmatically.
            setTimeout(() => document.querySelectorAll('select.pcrm-select-native').forEach(select => { const state = managed.get(select); if (state) updateLabel(state); }), 0);
        });
        document.addEventListener('keydown', event => { if (event.key === 'Escape' && active) { event.stopPropagation(); close(true); } }, true);
        window.addEventListener('resize', () => { if (active) position(active); });
        document.addEventListener('scroll', event => { if (active && !active.menu.contains(event.target)) position(active); }, true);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
