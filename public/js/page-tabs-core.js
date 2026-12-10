/*
 * Logic thuần (không đụng DOM) của chế độ tab kiểu Chrome — dùng chung cho trình duyệt (window.PageTabsCore)
 * và Node (require) để kiểm thử: `node --test tests/js`.
 *
 * Trạng thái: { v:1, seq:number, activeId:string|null, tabs:[{id,url,title,icon,opened}] }
 *  - url luôn là "đường dẫn + query" cùng origin (không hash, không origin ngoài, không javascript:).
 *  - Mọi hàm biến đổi đều trả về trạng thái MỚI (không sửa trạng thái cũ).
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.PageTabsCore = factory();
    }
})(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    var MAX_TABS = 12;
    var DEFAULT_ICON = 'bi-file-earmark';
    var DEFAULT_TITLE = 'Trang mới';
    // Các đường dẫn không bao giờ mở thành tab (đăng nhập/đăng xuất, tài nguyên tĩnh, ping).
    var BLOCKED_PATHS = ['/logout', '/login', '/register', '/forgot-password', '/reset-password', '/password', '/keep-alive', '/storage', '/build'];

    function sanitizeTitle(value) {
        var text = typeof value === 'string' ? value : '';
        text = text.replace(/[\u0000-\u001f\u007f]+/g, ' ').replace(/\s+/g, ' ').trim();
        if (text.length > 60) text = text.slice(0, 59).trim() + '…';
        return text || DEFAULT_TITLE;
    }

    function sanitizeIcon(value) {
        return typeof value === 'string' && /^bi-[a-z0-9-]{1,40}$/.test(value) ? value : DEFAULT_ICON;
    }

    function isBlockedPath(path) {
        return BLOCKED_PATHS.some(function (blocked) {
            return path === blocked || path.indexOf(blocked + '/') === 0;
        });
    }

    /**
     * Trả về "path?query" nếu input là URL hợp lệ cùng origin và đáng mở thành tab; ngược lại null.
     */
    function normalizeUrl(input, origin) {
        if (typeof input !== 'string' || typeof origin !== 'string') return null;
        var raw = input.trim();
        if (!raw || raw.length > 2048) return null;
        if (raw.charAt(0) === '#') return null;
        if (/^(javascript|data|vbscript|blob|file|mailto|tel):/i.test(raw)) return null;
        if (raw.slice(0, 2) === '//' || raw.indexOf('\\') !== -1) return null;
        var parsed;
        try {
            parsed = new URL(raw, origin + '/');
        } catch (e) {
            return null;
        }
        if (parsed.origin !== origin) return null;
        if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') return null;
        if (isBlockedPath(parsed.pathname)) return null;
        return parsed.pathname + parsed.search;
    }

    function emptyState() {
        return { v: 1, seq: 0, activeId: null, tabs: [] };
    }

    function clone(state) {
        return {
            v: 1,
            seq: state.seq,
            activeId: state.activeId,
            tabs: state.tabs.map(function (t) { return { id: t.id, url: t.url, title: t.title, icon: t.icon, opened: t.opened }; }),
        };
    }

    function indexOf(state, id) {
        for (var i = 0; i < state.tabs.length; i++) {
            if (state.tabs[i].id === id) return i;
        }
        return -1;
    }

    function findByUrl(state, url) {
        for (var i = 0; i < state.tabs.length; i++) {
            if (state.tabs[i].url === url) return state.tabs[i];
        }
        return null;
    }

    /**
     * Mở tab cho spec {url,title,icon}. Đã có tab cùng URL thì không nhân đôi (chỉ focus nếu activate).
     * opts: { activate (mặc định true), max (mặc định 12) }
     * Trả về { state, id, existed, evicted:[tab...] } — vượt quá max thì đóng tab CŨ NHẤT (không phải tab đang chọn / tab vừa mở).
     */
    function openTab(state, spec, opts) {
        opts = opts || {};
        var activate = opts.activate !== false;
        var max = opts.max || MAX_TABS;
        var next = clone(state);

        var existing = findByUrl(next, spec.url);
        if (existing) {
            if (activate) next.activeId = existing.id;
            return { state: next, id: existing.id, existed: true, evicted: [] };
        }

        next.seq += 1;
        var tab = {
            id: 't' + next.seq,
            url: spec.url,
            title: sanitizeTitle(spec.title),
            icon: sanitizeIcon(spec.icon),
            opened: next.seq,
        };
        next.tabs.push(tab);
        if (activate || next.activeId === null) next.activeId = tab.id;

        var evicted = [];
        while (next.tabs.length > max) {
            var victim = null;
            for (var i = 0; i < next.tabs.length; i++) {
                var candidate = next.tabs[i];
                if (candidate.id === next.activeId || candidate.id === tab.id) continue;
                if (victim === null || candidate.opened < victim.opened) victim = candidate;
            }
            if (victim === null) break;
            next.tabs.splice(indexOf(next, victim.id), 1);
            evicted.push(victim);
        }

        return { state: next, id: tab.id, existed: false, evicted: evicted };
    }

    function setActive(state, id) {
        if (indexOf(state, id) === -1) return state;
        var next = clone(state);
        next.activeId = id;
        return next;
    }

    /** Đóng tab; nếu đó là tab đang chọn thì chọn tab bên phải, không có thì bên trái. */
    function closeTab(state, id) {
        var index = indexOf(state, id);
        if (index === -1) return { state: state, activeId: state.activeId, closed: null };
        var next = clone(state);
        var closed = next.tabs.splice(index, 1)[0];
        if (next.activeId === id) {
            var neighbour = next.tabs[index] || next.tabs[index - 1] || null;
            next.activeId = neighbour ? neighbour.id : null;
        }
        return { state: next, activeId: next.activeId, closed: closed };
    }

    function closeOthers(state, id) {
        var keep = state.tabs.filter(function (t) { return t.id === id; });
        if (!keep.length) return { state: state, closed: [] };
        var closed = state.tabs.filter(function (t) { return t.id !== id; });
        var next = clone(state);
        next.tabs = next.tabs.filter(function (t) { return t.id === id; });
        next.activeId = id;
        return { state: next, closed: closed };
    }

    function closeAll(state) {
        var next = clone(state);
        var closed = next.tabs;
        next.tabs = [];
        next.activeId = null;
        return { state: next, closed: closed };
    }

    /** Đặt tab `id` ngay trước (after=false) hoặc ngay sau (after=true) tab `overId`. */
    function moveTabNear(state, id, overId, after) {
        var from = indexOf(state, id);
        var over = indexOf(state, overId);
        if (from === -1 || over === -1 || id === overId) return state;
        var next = clone(state);
        var moved = next.tabs.splice(from, 1)[0];
        var target = indexOf(next, overId) + (after ? 1 : 0);
        next.tabs.splice(target, 0, moved);
        return next;
    }

    /** Cập nhật url/title/icon của tab (đã được kiểm hợp lệ ở phía gọi cho url). */
    function updateTab(state, id, patch) {
        var index = indexOf(state, id);
        if (index === -1) return state;
        var next = clone(state);
        var tab = next.tabs[index];
        if (typeof patch.url === 'string') tab.url = patch.url;
        if (typeof patch.title === 'string') tab.title = sanitizeTitle(patch.title);
        if (typeof patch.icon === 'string') tab.icon = sanitizeIcon(patch.icon);
        return next;
    }

    /** Chỉ lưu URL + tiêu đề + icon + thứ tự + tab đang chọn (không dữ liệu nhạy cảm). */
    function serialize(state) {
        return JSON.stringify({
            v: 1,
            seq: state.seq,
            active: state.activeId,
            tabs: state.tabs.map(function (t) { return { id: t.id, url: t.url, title: t.title, icon: t.icon, opened: t.opened }; }),
        });
    }

    /** Khôi phục từ chuỗi đã lưu; bỏ mọi mục không hợp lệ, loại trùng URL, giới hạn số tab. */
    function restore(raw, opts) {
        opts = opts || {};
        var origin = opts.origin;
        var max = opts.max || MAX_TABS;
        var state = emptyState();
        var data;
        try {
            data = typeof raw === 'string' ? JSON.parse(raw) : null;
        } catch (e) {
            return state;
        }
        if (!data || typeof data !== 'object' || data.v !== 1 || !Array.isArray(data.tabs)) return state;

        var seen = {};
        var maxSeq = 0;
        data.tabs.forEach(function (t) {
            if (!t || typeof t !== 'object' || state.tabs.length >= max) return;
            var url = normalizeUrl(t.url, origin);
            if (!url || seen[url]) return;
            seen[url] = true;
            var id = typeof t.id === 'string' && /^t\d{1,9}$/.test(t.id) ? t.id : null;
            if (!id || indexOf(state, id) !== -1) id = 't' + (maxSeq + 1);
            var opened = typeof t.opened === 'number' && isFinite(t.opened) ? t.opened : maxSeq + 1;
            maxSeq = Math.max(maxSeq, parseInt(id.slice(1), 10), opened);
            state.tabs.push({ id: id, url: url, title: sanitizeTitle(t.title), icon: sanitizeIcon(t.icon), opened: opened });
        });
        state.seq = Math.max(maxSeq, typeof data.seq === 'number' && isFinite(data.seq) ? data.seq : 0);
        state.activeId = indexOf(state, data.active) !== -1 ? data.active : (state.tabs[0] ? state.tabs[0].id : null);
        return state;
    }

    /** Khoá localStorage theo user id (chỉ nhận số nguyên dương); sai id => null (tắt tính năng). */
    function storageKey(userId, kind) {
        var id = String(userId == null ? '' : userId);
        if (!/^\d{1,12}$/.test(id)) return null;
        return 'pcrm.' + (kind || 'tabs') + '.v1.u' + id;
    }

    /**
     * Quyết định cách xử lý một cú click vào link: 'none' (để trình duyệt tự xử lý), 'open' (mở/chuyển tab),
     * 'background' (Ctrl/Cmd/chuột giữa: mở tab mới ở nền). e: { button, ctrlKey, metaKey, shiftKey, altKey,
     * defaultPrevented, target, download, noTab, href }.
     */
    function classifyClick(e, origin) {
        if (!e || e.defaultPrevented) return 'none';
        if (e.shiftKey || e.altKey) return 'none';
        if (e.button !== 0 && e.button !== 1) return 'none';
        if (e.download || e.noTab) return 'none';
        if (e.target && e.target !== '_self') return 'none';
        if (normalizeUrl(e.href, origin) === null) return 'none';
        if (e.button === 1 || e.ctrlKey || e.metaKey) return 'background';
        return 'open';
    }

    return {
        MAX_TABS: MAX_TABS,
        sanitizeTitle: sanitizeTitle,
        sanitizeIcon: sanitizeIcon,
        normalizeUrl: normalizeUrl,
        emptyState: emptyState,
        openTab: openTab,
        setActive: setActive,
        closeTab: closeTab,
        closeOthers: closeOthers,
        closeAll: closeAll,
        moveTabNear: moveTabNear,
        updateTab: updateTab,
        findByUrl: findByUrl,
        serialize: serialize,
        restore: restore,
        storageKey: storageKey,
        classifyClick: classifyClick,
    };
});
