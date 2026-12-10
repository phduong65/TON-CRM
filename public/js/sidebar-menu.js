/*
 * Sidebar dạng nhóm cha -> mục con (Vanilla JS, không framework).
 * - Mỗi nhóm là nút [data-sidebar-group-toggle] (aria-expanded / aria-controls) điều khiển khối .sidebar-group-items.
 * - Nhóm chứa trang hiện tại do server render sẵn ở trạng thái mở; các nhóm còn lại nhớ thu/mở ở localStorage
 *   (khoá "sidebarGroup:<key>").
 * - Khi sidebar thu nhỏ (html.sidebar-collapsed, chỉ desktop): mỗi nhóm chỉ còn icon; rê chuột / click / focus
 *   icon nhóm để mở flyout liệt kê mục con.
 */
(function () {
    'use strict';

    var STORAGE_PREFIX = 'sidebarGroup:';
    var root = document.documentElement;

    function store(key, value) {
        try { localStorage.setItem(STORAGE_PREFIX + key, value); } catch (e) { /* bỏ qua */ }
    }
    function read(key) {
        try { return localStorage.getItem(STORAGE_PREFIX + key); } catch (e) { return null; }
    }
    function isCollapsed() {
        return root.classList.contains('sidebar-collapsed');
    }

    function setOpen(group, open) {
        var toggle = group.querySelector('[data-sidebar-group-toggle]');
        var items = group.querySelector('.sidebar-group-items');
        if (!toggle || !items) return;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        items.classList.toggle('hidden', !open);
    }

    function isOpen(group) {
        var toggle = group.querySelector('[data-sidebar-group-toggle]');
        return !!toggle && toggle.getAttribute('aria-expanded') === 'true';
    }

    // ── Khôi phục trạng thái thu/mở đã lưu (nhóm có trang hiện tại luôn mở) ──
    function restoreStates() {
        document.querySelectorAll('[data-sidebar-menu] .sidebar-group').forEach(function (group) {
            if (group.hasAttribute('data-has-active')) { setOpen(group, true); return; }
            var saved = read(group.dataset.group);
            if (saved === '1') setOpen(group, true);
            else if (saved === '0') setOpen(group, false);
        });
    }

    // ── Flyout khi sidebar thu nhỏ ──
    var flyout = null;
    var flyoutOwner = null;
    var closeTimer = null;

    function ensureFlyout() {
        if (flyout) return flyout;
        flyout = document.createElement('div');
        flyout.id = 'sidebar-flyout';
        flyout.className = 'hidden fixed z-[9998] w-60 max-h-[80vh] overflow-y-auto rounded-xl border border-slate-200 bg-white p-2 shadow-2xl dark:border-slate-700 dark:bg-slate-800';
        flyout.setAttribute('role', 'group');
        flyout.addEventListener('mouseenter', cancelClose);
        flyout.addEventListener('mouseleave', scheduleClose);
        document.body.appendChild(flyout);
        return flyout;
    }

    function cancelClose() {
        if (closeTimer) { clearTimeout(closeTimer); closeTimer = null; }
    }
    function scheduleClose() {
        cancelClose();
        closeTimer = setTimeout(closeFlyout, 180);
    }

    function closeFlyout() {
        cancelClose();
        if (flyout) flyout.classList.add('hidden');
        if (flyoutOwner) flyoutOwner.setAttribute('aria-expanded', isCollapsed() ? 'false' : flyoutOwner.getAttribute('aria-expanded'));
        flyoutOwner = null;
    }

    function openFlyout(toggle) {
        var group = toggle.closest('.sidebar-group');
        if (!group) return;
        cancelClose();
        var panel = ensureFlyout();
        if (flyoutOwner && flyoutOwner !== toggle) flyoutOwner.setAttribute('aria-expanded', 'false');
        flyoutOwner = toggle;
        toggle.setAttribute('aria-expanded', 'true');

        panel.textContent = '';
        var title = document.createElement('p');
        title.className = 'px-3 pb-1.5 pt-1 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400';
        title.textContent = (group.querySelector('.sidebar-group-label') || toggle).textContent.trim();
        panel.appendChild(title);
        panel.setAttribute('aria-label', title.textContent);

        group.querySelectorAll('.sidebar-group-items a').forEach(function (link) {
            panel.appendChild(link.cloneNode(true));
        });

        panel.classList.remove('hidden');
        var rect = toggle.getBoundingClientRect();
        var height = panel.offsetHeight;
        var top = Math.max(8, Math.min(rect.top, window.innerHeight - height - 8));
        panel.style.left = (rect.right + 8) + 'px';
        panel.style.top = top + 'px';
    }

    function onCollapseChange() {
        closeFlyout();
        document.querySelectorAll('#left-panel .sidebar-group').forEach(function (group) {
            var toggle = group.querySelector('[data-sidebar-group-toggle]');
            if (!toggle) return;
            // Thu nhỏ: aria-expanded mô tả flyout (đóng). Mở rộng: trả về trạng thái của khối mục con.
            toggle.setAttribute('aria-expanded', !isCollapsed() && !group.querySelector('.sidebar-group-items').classList.contains('hidden') ? 'true' : 'false');
        });
    }

    // ── Sự kiện ──
    document.addEventListener('click', function (event) {
        var toggle = event.target.closest && event.target.closest('[data-sidebar-group-toggle]');
        if (toggle) {
            var group = toggle.closest('.sidebar-group');
            if (isCollapsed() && toggle.closest('#left-panel')) {
                // Rê chuột/focus đã mở flyout; click chỉ đảm bảo flyout đang mở (đóng bằng Esc/click ra ngoài).
                openFlyout(toggle);
                return;
            }
            var open = !isOpen(group);
            setOpen(group, open);
            store(group.dataset.group, open ? '1' : '0');
            return;
        }
        if (flyout && !flyout.classList.contains('hidden') && !flyout.contains(event.target)) closeFlyout();
    });

    document.addEventListener('mouseover', function (event) {
        if (!isCollapsed()) return;
        var toggle = event.target.closest && event.target.closest('#left-panel [data-sidebar-group-toggle]');
        if (toggle) openFlyout(toggle);
    });
    document.addEventListener('mouseout', function (event) {
        if (!isCollapsed()) return;
        var toggle = event.target.closest && event.target.closest('#left-panel [data-sidebar-group-toggle]');
        if (toggle) scheduleClose();
    });
    document.addEventListener('focusin', function (event) {
        if (!isCollapsed()) return;
        var toggle = event.target.closest && event.target.closest('#left-panel [data-sidebar-group-toggle]');
        if (toggle) openFlyout(toggle);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && flyout && !flyout.classList.contains('hidden')) {
            var owner = flyoutOwner;
            closeFlyout();
            if (owner) owner.focus();
            return;
        }
        // Mũi tên lên/xuống: di chuyển giữa nút nhóm và các mục đang hiển thị trong sidebar.
        if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && !event.altKey && !event.ctrlKey && !event.metaKey) {
            var current = document.activeElement;
            var nav = current && current.closest ? current.closest('[data-sidebar-menu]') : null;
            if (!nav || isCollapsed() && nav.dataset.sidebarMenu === 'desktop') return;
            var focusables = Array.prototype.filter.call(
                nav.querySelectorAll('[data-sidebar-group-toggle], .sidebar-group-items a'),
                function (el) { return el.offsetParent !== null; }
            );
            var index = focusables.indexOf(current);
            if (index === -1) return;
            var next = focusables[index + (event.key === 'ArrowDown' ? 1 : -1)];
            if (next) { event.preventDefault(); next.focus(); }
        }
    });

    window.addEventListener('resize', closeFlyout);
    window.SidebarMenu = { onCollapseChange: onCollapseChange, restoreStates: restoreStates };

    restoreStates();
    onCollapseChange();
})();
