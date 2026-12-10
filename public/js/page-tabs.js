/*
 * Chế độ tab kiểu Chrome (chỉ desktop): mỗi tab là một <iframe> cùng origin chứa CHÍNH trang Blade hiện có.
 *  - Cửa sổ cha ("host"): thanh tab (#page-tabs-bar) + vùng iframe (#page-tabs-frames); nội dung riêng của host bị ẩn.
 *  - Trang trong iframe ("child", html.is-embedded): ẩn sidebar/topbar; báo URL + tiêu đề cho cha qua postMessage.
 * Logic thuần (mở/đóng/đảo thứ tự/lưu-khôi phục) nằm ở public/js/page-tabs-core.js.
 * Phím tắt đóng tab: Alt+W (Ctrl+W do trình duyệt giữ, trang web không chặn được).
 */
(function () {
    'use strict';

    var Core = window.PageTabsCore;
    if (!Core) return;

    var root = document.documentElement;
    var ORIGIN = location.origin;

    // ───────────────────────── Trang con trong iframe ─────────────────────────
    function initChild() {
        function post(message) {
            try { window.parent.postMessage(message, ORIGIN); } catch (e) { /* bỏ qua */ }
        }
        function sendLoaded() {
            post({ type: 'page-tabs:loaded', url: location.pathname + location.search, title: document.title });
        }
        document.addEventListener('DOMContentLoaded', sendLoaded);
        window.addEventListener('load', sendLoaded);

        // Alt+W trong iframe: chuyển cho cha đóng tab hiện tại.
        document.addEventListener('keydown', function (event) {
            if (event.altKey && !event.ctrlKey && !event.metaKey && (event.key === 'w' || event.key === 'W')) {
                event.preventDefault();
                post({ type: 'page-tabs:close-active' });
            }
        });

        // Cha đổi giao diện sáng/tối: đồng bộ ngay cho trang trong khung.
        window.addEventListener('message', function (event) {
            if (event.origin !== ORIGIN || event.source !== window.parent) return;
            var data = event.data;
            if (data && data.type === 'page-tabs:theme') root.classList.toggle('dark', !!data.dark);
        });
    }

    if (root.classList.contains('is-embedded')) {
        initChild();
        return;
    }

    // ───────────────────────── Cửa sổ cha (host) ─────────────────────────
    var bar = document.getElementById('page-tabs-bar');
    var framesBox = document.getElementById('page-tabs-frames');
    if (!bar || !framesBox) return;

    var tabsKey = Core.storageKey(bar.dataset.userId, 'tabs');
    var enabledKey = Core.storageKey(bar.dataset.userId, 'tabs.enabled');
    var dashboardUrl = Core.normalizeUrl(bar.dataset.dashboardUrl || '/dashboard', ORIGIN) || '/dashboard';
    var loginUrl = bar.dataset.loginUrl || '/login';
    var appName = bar.dataset.appName || 'TON-HR';
    var maxTabs = Core.MAX_TABS;

    function lsGet(key) { try { return key ? localStorage.getItem(key) : null; } catch (e) { return null; } }
    function lsSet(key, value) { try { if (key) localStorage.setItem(key, value); } catch (e) { /* bỏ qua */ } }
    function lsRemove(key) { try { if (key) localStorage.removeItem(key); } catch (e) { /* bỏ qua */ } }

    // Nút Bật/Tắt chế độ tab (menu người dùng + thanh tab) — hoạt động cả khi chế độ đang tắt.
    function bindToggles() {
        document.querySelectorAll('[data-page-tabs-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var turnOn = !root.classList.contains('pcrm-tabs-on');
                lsSet(enabledKey, turnOn ? '1' : '0');
                // Khi tắt: về đúng trang của tab đang chọn để không mất vị trí; khi bật: tải lại để dựng thanh tab.
                var target = location.pathname + location.search;
                if (!turnOn && activeTab()) target = activeTab().url;
                location.href = target;
            });
            var on = root.classList.contains('pcrm-tabs-on');
            btn.setAttribute('aria-pressed', on ? 'true' : 'false');
            var label = btn.querySelector('[data-page-tabs-toggle-label]');
            if (label) label.textContent = on ? 'Tắt chế độ tab' : 'Bật chế độ tab';
        });
    }

    var state = Core.emptyState();
    function activeTab() {
        for (var i = 0; i < state.tabs.length; i++) if (state.tabs[i].id === state.activeId) return state.tabs[i];
        return null;
    }

    var enabled = root.classList.contains('pcrm-tabs-on');
    if (!enabled) {
        bindToggles();
        return;
    }

    // Đăng xuất: xoá toàn bộ dữ liệu tab của người dùng này khỏi trình duyệt.
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (form instanceof HTMLFormElement && /\/logout\/?$/.test(form.getAttribute('action') || '')) {
            lsRemove(tabsKey);
            lsRemove(enabledKey);
        }
    }, true);

    var list = document.getElementById('page-tabs-list');
    var menu = document.getElementById('page-tabs-menu');
    var notice = document.getElementById('page-tabs-notice');
    var frames = {};
    var noticeTimer = null;
    var dragId = null;
    var menuTabId = null;

    function fail() {
        // Có lỗi bất ngờ: tắt chế độ tab cho lần này để trang vẫn dùng được như cũ.
        root.classList.remove('pcrm-tabs-on');
    }

    function save() {
        lsSet(tabsKey, Core.serialize(state));
    }

    function showNotice(text) {
        if (!notice) return;
        notice.textContent = text;
        notice.classList.remove('hidden');
        if (noticeTimer) clearTimeout(noticeTimer);
        noticeTimer = setTimeout(function () { notice.classList.add('hidden'); }, 5000);
    }

    // ── iframe ──
    function ensureFrame(tab) {
        var frame = frames[tab.id];
        if (!frame) {
            frame = document.createElement('iframe');
            frame.className = 'page-tab-frame hidden';
            frame.dataset.tabId = tab.id;
            frame.setAttribute('title', tab.title);
            frame.id = 'page-tab-panel-' + tab.id;
            framesBox.appendChild(frame);
            frames[tab.id] = frame;
        }
        return frame;
    }

    // Lazy: chỉ nạp iframe khi tab được chọn lần đầu.
    function loadIfNeeded(tab) {
        var frame = ensureFrame(tab);
        if (!frame.dataset.loaded) {
            frame.dataset.loaded = '1';
            frame.src = tab.url;
        }
        return frame;
    }

    function removeFrame(id) {
        var frame = frames[id];
        if (frame) {
            frame.src = 'about:blank';
            frame.remove();
            delete frames[id];
        }
    }

    function reloadTab(id) {
        var tab = state.tabs.filter(function (t) { return t.id === id; })[0];
        if (!tab) return;
        var frame = frames[id];
        if (!frame || !frame.dataset.loaded) { loadIfNeeded(tab); return; }
        try { frame.contentWindow.location.reload(); } catch (e) { frame.src = tab.url; }
    }

    // ── Vẽ thanh tab + đồng bộ iframe ──
    function render() {
        var active = activeTab();

        list.textContent = '';
        state.tabs.forEach(function (tab) {
            var isActive = active && tab.id === active.id;
            var el = document.createElement('div');
            el.className = 'page-tab' + (isActive ? ' is-active' : '');
            el.id = 'page-tab-' + tab.id;
            el.dataset.tabId = tab.id;
            el.setAttribute('role', 'tab');
            el.setAttribute('aria-selected', isActive ? 'true' : 'false');
            el.setAttribute('aria-controls', 'page-tab-panel-' + tab.id);
            el.tabIndex = isActive ? 0 : -1;
            el.draggable = true;
            el.title = tab.title;

            var icon = document.createElement('i');
            icon.className = 'bi ' + tab.icon + ' page-tab-icon';
            icon.setAttribute('aria-hidden', 'true');

            var title = document.createElement('span');
            title.className = 'page-tab-title';
            title.textContent = tab.title;

            var close = document.createElement('button');
            close.type = 'button';
            close.className = 'page-tab-close';
            close.tabIndex = -1;
            close.setAttribute('aria-label', 'Đóng tab ' + tab.title);
            var x = document.createElement('i');
            x.className = 'bi bi-x';
            x.setAttribute('aria-hidden', 'true');
            close.appendChild(x);

            el.append(icon, title, close);
            list.appendChild(el);
        });

        // iframe chỉ được tạo/nạp khi tab được chọn lần đầu (lazy); tab nền giữ nguyên iframe, chỉ ẩn bằng class hidden.
        var ids = {};
        state.tabs.forEach(function (tab) { ids[tab.id] = true; });
        Object.keys(frames).forEach(function (id) { if (!ids[id]) removeFrame(id); });

        state.tabs.forEach(function (tab) {
            var isActive = active && tab.id === active.id;
            var frame = isActive ? loadIfNeeded(tab) : frames[tab.id];
            if (!frame) return;
            frame.classList.toggle('hidden', !isActive);
            frame.setAttribute('title', tab.title);
        });

        framesBox.classList.toggle('page-tabs-empty', !active);
        var activeEl = active ? document.getElementById('page-tab-' + active.id) : null;
        if (activeEl && activeEl.scrollIntoView) activeEl.scrollIntoView({ block: 'nearest', inline: 'nearest' });

        if (active) {
            if (location.pathname + location.search !== active.url) {
                try { history.replaceState(null, '', active.url); } catch (e) { /* bỏ qua */ }
            }
            document.title = active.title + ' — ' + appName;
        }
        save();
    }

    function guessIcon() {
        var link = document.querySelector('#left-panel .sidebar-link-active i.bi');
        return link ? iconFrom(link.parentElement) : null;
    }

    function iconFrom(anchor) {
        var node = anchor && anchor.querySelector ? anchor.querySelector('i.bi') : null;
        if (!node) return null;
        for (var i = 0; i < node.classList.length; i++) {
            var cls = node.classList[i];
            if (cls.indexOf('bi-') === 0 && cls.indexOf('bi-chevron') !== 0) return cls;
        }
        return null;
    }

    function titleFrom(anchor) {
        var custom = anchor.getAttribute('data-tab-title');
        if (custom) return custom;
        var spans = anchor.querySelectorAll('span');
        for (var i = 0; i < spans.length; i++) {
            if (!spans[i].classList.contains('rounded-full') && spans[i].textContent.trim()) return spans[i].textContent;
        }
        return anchor.textContent;
    }

    // ── Hành động ──
    function openUrl(url, spec, activate) {
        var result = Core.openTab(state, { url: url, title: spec && spec.title, icon: spec && spec.icon }, { activate: activate, max: maxTabs });
        state = result.state;
        if (result.evicted.length) {
            result.evicted.forEach(function (tab) { removeFrame(tab.id); });
            showNotice('Đã đóng tab cũ nhất (' + result.evicted[0].title + ') vì vượt quá ' + maxTabs + ' tab.');
        }
        render();
        return result;
    }

    function activate(id) {
        var next = Core.setActive(state, id);
        if (next === state) return;
        state = next;
        render();
    }

    function closeTab(id) {
        var result = Core.closeTab(state, id);
        if (!result.closed) return;
        state = result.state;
        removeFrame(id);
        if (!state.tabs.length) {
            // Đóng hết: mở lại Bảng điều khiển (luôn có ít nhất một tab, giống Chrome không để cửa sổ trống).
            openUrl(dashboardUrl, { title: 'Bảng điều khiển', icon: 'bi-speedometer2' }, true);
            return;
        }
        render();
        var el = document.getElementById('page-tab-' + state.activeId);
        if (el) el.focus({ preventScroll: true });
    }

    function closeOthers(id) {
        var result = Core.closeOthers(state, id);
        state = result.state;
        result.closed.forEach(function (tab) { removeFrame(tab.id); });
        render();
    }

    function closeAll() {
        var result = Core.closeAll(state);
        state = result.state;
        result.closed.forEach(function (tab) { removeFrame(tab.id); });
        openUrl(dashboardUrl, { title: 'Bảng điều khiển', icon: 'bi-speedometer2' }, true);
    }

    // ── Click vào link ở khung chính (sidebar, topbar, flyout, kết quả tìm kiếm...) ──
    function handleLinkClick(event) {
        var anchor = event.target.closest ? event.target.closest('a[href]') : null;
        if (!anchor) return;
        // Link nhảy neo trong trang (vd. "Bỏ qua điều hướng") để trình duyệt tự xử lý.
        if ((anchor.getAttribute('href') || '').charAt(0) === '#') return;
        var kind = Core.classifyClick({
            button: event.button,
            ctrlKey: event.ctrlKey, metaKey: event.metaKey, shiftKey: event.shiftKey, altKey: event.altKey,
            defaultPrevented: event.defaultPrevented,
            target: anchor.getAttribute('target') || '',
            download: anchor.hasAttribute('download'),
            noTab: anchor.hasAttribute('data-no-tab'),
            href: anchor.href,
        }, ORIGIN);
        if (kind === 'none') return;

        event.preventDefault();
        var url = Core.normalizeUrl(anchor.href, ORIGIN);
        var dialog = anchor.closest('[role="dialog"]');
        if (dialog && dialog.id && typeof window.closeModal === 'function') window.closeModal(dialog.id);
        openUrl(url, { title: titleFrom(anchor), icon: iconFrom(anchor) }, kind === 'open');
        if (kind === 'background') flashTab(url);
    }

    function flashTab(url) {
        var tab = Core.findByUrl(state, url);
        var el = tab ? document.getElementById('page-tab-' + tab.id) : null;
        if (!el) return;
        el.classList.add('is-flash');
        setTimeout(function () { el.classList.remove('is-flash'); }, 700);
    }

    document.addEventListener('click', handleLinkClick);
    // Chuột giữa vào link cũng mở tab nền: chặn autoscroll ở mousedown, xử lý ở auxclick.
    document.addEventListener('mousedown', function (event) {
        if (event.button === 1 && event.target.closest && event.target.closest('a[href], .page-tab')) event.preventDefault();
    });
    document.addEventListener('auxclick', function (event) {
        if (event.button !== 1) return;
        var tabEl = event.target.closest && event.target.closest('.page-tab');
        if (tabEl) { event.preventDefault(); closeTab(tabEl.dataset.tabId); return; }
        handleLinkClick(event);
    });

    // ── Tương tác trên thanh tab ──
    list.addEventListener('click', function (event) {
        var tabEl = event.target.closest('.page-tab');
        if (!tabEl) return;
        if (event.target.closest('.page-tab-close')) { closeTab(tabEl.dataset.tabId); return; }
        activate(tabEl.dataset.tabId);
    });

    list.addEventListener('keydown', function (event) {
        var tabEl = event.target.closest && event.target.closest('.page-tab');
        if (!tabEl) return;
        var tabs = Array.prototype.slice.call(list.querySelectorAll('.page-tab'));
        var index = tabs.indexOf(tabEl);
        var focusTab = function (i) {
            var el = tabs[(i + tabs.length) % tabs.length];
            if (el) { el.tabIndex = 0; el.focus(); }
        };
        if (event.key === 'ArrowRight') { event.preventDefault(); focusTab(index + 1); }
        else if (event.key === 'ArrowLeft') { event.preventDefault(); focusTab(index - 1); }
        else if (event.key === 'Home') { event.preventDefault(); focusTab(0); }
        else if (event.key === 'End') { event.preventDefault(); focusTab(tabs.length - 1); }
        else if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); activate(tabEl.dataset.tabId); }
        else if (event.key === 'Delete') { event.preventDefault(); closeTab(tabEl.dataset.tabId); }
        else if (event.key === 'ContextMenu' || (event.shiftKey && event.key === 'F10')) {
            event.preventDefault();
            var rect = tabEl.getBoundingClientRect();
            showMenu(tabEl.dataset.tabId, rect.left, rect.bottom);
        }
    });

    // Cuộn dọc chuột => cuộn ngang thanh tab.
    list.addEventListener('wheel', function (event) {
        if (Math.abs(event.deltaY) > Math.abs(event.deltaX)) {
            list.scrollLeft += event.deltaY;
            event.preventDefault();
        }
    }, { passive: false });

    // ── Menu chuột phải ──
    function hideMenu() {
        if (menu) menu.classList.add('hidden');
        menuTabId = null;
    }
    function showMenu(id, x, y) {
        if (!menu) return;
        menuTabId = id;
        menu.classList.remove('hidden');
        var width = menu.offsetWidth, height = menu.offsetHeight;
        menu.style.left = Math.max(4, Math.min(x, window.innerWidth - width - 4)) + 'px';
        menu.style.top = Math.max(4, Math.min(y, window.innerHeight - height - 4)) + 'px';
        var first = menu.querySelector('button');
        if (first) first.focus();
    }
    list.addEventListener('contextmenu', function (event) {
        var tabEl = event.target.closest('.page-tab');
        if (!tabEl) return;
        event.preventDefault();
        showMenu(tabEl.dataset.tabId, event.clientX, event.clientY);
    });
    if (menu) {
        menu.addEventListener('click', function (event) {
            var btn = event.target.closest('[data-tab-action]');
            if (!btn || !menuTabId) return;
            var id = menuTabId;
            hideMenu();
            switch (btn.dataset.tabAction) {
                case 'close': closeTab(id); break;
                case 'close-others': closeOthers(id); break;
                case 'close-all': closeAll(); break;
                case 'reload': reloadTab(id); break;
            }
        });
        menu.addEventListener('keydown', function (event) {
            var items = Array.prototype.slice.call(menu.querySelectorAll('button'));
            var index = items.indexOf(document.activeElement);
            if (event.key === 'ArrowDown') { event.preventDefault(); items[(index + 1) % items.length].focus(); }
            else if (event.key === 'ArrowUp') { event.preventDefault(); items[(index - 1 + items.length) % items.length].focus(); }
            else if (event.key === 'Escape') { event.preventDefault(); var id = menuTabId; hideMenu(); var el = id && document.getElementById('page-tab-' + id); if (el) el.focus(); }
        });
    }
    document.addEventListener('click', function (event) { if (menu && !menu.contains(event.target)) hideMenu(); });
    window.addEventListener('blur', hideMenu);
    window.addEventListener('resize', hideMenu);

    // ── Kéo thả đổi thứ tự (HTML5 DnD) ──
    function clearDropMarks() {
        list.querySelectorAll('.drop-before, .drop-after').forEach(function (el) { el.classList.remove('drop-before', 'drop-after'); });
    }
    list.addEventListener('dragstart', function (event) {
        var tabEl = event.target.closest && event.target.closest('.page-tab');
        if (!tabEl) return;
        dragId = tabEl.dataset.tabId;
        event.dataTransfer.effectAllowed = 'move';
        try { event.dataTransfer.setData('text/plain', dragId); } catch (e) { /* bỏ qua */ }
        tabEl.classList.add('is-dragging');
    });
    list.addEventListener('dragover', function (event) {
        if (!dragId) return;
        var tabEl = event.target.closest('.page-tab');
        if (!tabEl || tabEl.dataset.tabId === dragId) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        var rect = tabEl.getBoundingClientRect();
        var after = event.clientX > rect.left + rect.width / 2;
        clearDropMarks();
        tabEl.classList.add(after ? 'drop-after' : 'drop-before');
    });
    list.addEventListener('drop', function (event) {
        if (!dragId) return;
        var tabEl = event.target.closest('.page-tab');
        if (!tabEl || tabEl.dataset.tabId === dragId) return;
        event.preventDefault();
        var rect = tabEl.getBoundingClientRect();
        var after = event.clientX > rect.left + rect.width / 2;
        state = Core.moveTabNear(state, dragId, tabEl.dataset.tabId, after);
        dragId = null;
        clearDropMarks();
        render();
    });
    list.addEventListener('dragend', function () {
        dragId = null;
        clearDropMarks();
        list.querySelectorAll('.is-dragging').forEach(function (el) { el.classList.remove('is-dragging'); });
    });

    // ── Nút "+", làm mới, mở trong cửa sổ trình duyệt mới ──
    var addBtn = document.getElementById('page-tabs-add');
    if (addBtn) addBtn.addEventListener('click', function () {
        openUrl(dashboardUrl, { title: 'Bảng điều khiển', icon: 'bi-speedometer2' }, true);
    });
    var refreshBtn = document.getElementById('page-tabs-refresh');
    if (refreshBtn) refreshBtn.addEventListener('click', function () { if (state.activeId) reloadTab(state.activeId); });
    var popoutBtn = document.getElementById('page-tabs-popout');
    if (popoutBtn) popoutBtn.addEventListener('click', function () {
        var tab = activeTab();
        if (tab) window.open(tab.url, '_blank', 'noopener');
    });

    // ── Phím tắt: Alt+W đóng tab hiện tại ──
    document.addEventListener('keydown', function (event) {
        if (event.altKey && !event.ctrlKey && !event.metaKey && (event.key === 'w' || event.key === 'W')) {
            event.preventDefault();
            if (state.activeId) closeTab(state.activeId);
        } else if (event.key === 'Escape') {
            hideMenu();
        }
    });

    // ── Tin nhắn từ iframe (kiểm origin + đúng cửa sổ con của một tab) ──
    window.addEventListener('message', function (event) {
        if (event.origin !== ORIGIN) return;
        var data = event.data;
        if (!data || typeof data.type !== 'string') return;
        var tabId = null;
        Object.keys(frames).forEach(function (id) {
            if (frames[id].contentWindow === event.source) tabId = id;
        });
        if (!tabId) return;

        if (data.type === 'page-tabs:auth-required') {
            // Hết phiên / trang đăng nhập trong khung: đưa cả cửa sổ cha tới trang đăng nhập.
            window.location.href = loginUrl;
        } else if (data.type === 'page-tabs:close-active') {
            if (tabId === state.activeId) closeTab(tabId);
        } else if (data.type === 'page-tabs:loaded') {
            var url = Core.normalizeUrl(data.url, ORIGIN);
            var patch = { title: typeof data.title === 'string' ? data.title : '' };
            if (url) patch.url = url;
            state = Core.updateTab(state, tabId, patch);
            render();
        }
    });

    // ── Đổi giao diện sáng/tối ngay tại khung chính, không tải lại (giữ nguyên trạng thái các tab) ──
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement) || !/\/theme\/toggle\/?$/.test(form.getAttribute('action') || '')) return;
        event.preventDefault();
        var dark = !root.classList.contains('dark');
        var submitButton = form.querySelector('button[type="submit"]');
        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        }).then(function (response) {
            if (!response.ok && response.status !== 0 && !response.redirected) throw new Error('theme');
            root.classList.toggle('dark', dark);
            form.querySelectorAll('i.bi-sun, i.bi-moon').forEach(function (icon) {
                icon.classList.toggle('hidden', icon.classList.contains('bi-sun') ? dark : !dark);
            });
            Object.keys(frames).forEach(function (id) {
                try { frames[id].contentWindow.postMessage({ type: 'page-tabs:theme', dark: dark }, ORIGIN); } catch (e) { /* bỏ qua */ }
            });
        }).catch(function () { form.submit(); }).then(function () {
            // Bộ chặn double-submit chung của layout đã khoá nút ngay lúc submit; mở lại vì trang không tải lại.
            if (submitButton) {
                submitButton.disabled = false;
                submitButton.classList.remove('opacity-60', 'cursor-not-allowed');
            }
        });
    }, true);

    // Cửa sổ thu hẹp dưới 1024px: bỏ chế độ tab, mở thẳng trang của tab đang chọn.
    var mq = window.matchMedia('(min-width: 1024px)');
    var onMq = function () {
        if (!mq.matches && activeTab()) location.href = activeTab().url;
    };
    if (mq.addEventListener) mq.addEventListener('change', onMq);

    // ── Khởi tạo: khôi phục tab, bảo đảm có tab cho URL hiện tại ──
    try {
        state = Core.restore(lsGet(tabsKey), { origin: ORIGIN, max: maxTabs });
        var current = Core.normalizeUrl(location.pathname + location.search, ORIGIN);
        if (!current) {
            fail();
            bindToggles();
            return;
        }
        var existing = Core.findByUrl(state, current);
        if (existing) {
            state = Core.setActive(state, existing.id);
        } else {
            var result = Core.openTab(state, { url: current, title: document.title, icon: guessIcon() }, { activate: true, max: maxTabs });
            state = result.state;
        }
        render();
        bindToggles();
    } catch (error) {
        fail();
        if (window.console) console.error('page-tabs:', error);
    }

    window.PageTabs = {
        open: function (url) {
            var normalized = Core.normalizeUrl(url, ORIGIN);
            if (normalized) openUrl(normalized, {}, true);
        },
        isActive: function () { return root.classList.contains('pcrm-tabs-on'); },
    };
})();
