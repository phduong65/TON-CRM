// Chạy: node --test tests/js   (không cần cài thêm gói nào)
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// package.json khai báo "type":"module" nên file UMD trong public/js không require() được trực tiếp:
// nạp mã nguồn rồi chạy với một đối tượng `module` giả (đúng cách file này hoạt động như CommonJS).
const source = readFileSync(new URL('../../public/js/page-tabs-core.js', import.meta.url), 'utf8');
const sandbox = { exports: {} };
new Function('module', 'self', source)(sandbox, undefined);
const Core = sandbox.exports;
const ORIGIN = 'https://hr.example.com';

const open = (state, url, extra = {}, opts = {}) => Core.openTab(state, { url, title: extra.title ?? url, icon: extra.icon }, opts);

test('normalizeUrl chỉ nhận URL cùng origin, bỏ hash, từ chối javascript:/origin ngoài/đăng nhập', () => {
    assert.equal(Core.normalizeUrl('/payroll?month=2026-07#top', ORIGIN), '/payroll?month=2026-07');
    assert.equal(Core.normalizeUrl(ORIGIN + '/assets', ORIGIN), '/assets');
    assert.equal(Core.normalizeUrl('assets', ORIGIN), '/assets');
    const bads = ['javascript:alert(1)', ' JavaScript:alert(1)', 'data:text/html,x', '//evil.com/x', 'https://evil.com/x', 'http://hr.example.com/x', '\\\\evil.com', '#', '', null, undefined, 42, '/login', '/logout', '/login/x', '/keep-alive', '/storage/a.pdf', '/build/app.js'];
    for (const bad of bads) {
        assert.equal(Core.normalizeUrl(bad, ORIGIN), null, String(bad));
    }
    assert.equal(Core.normalizeUrl('/loginx', ORIGIN), '/loginx', 'chỉ chặn đúng đường dẫn, không chặn tiền tố chữ');
});

test('sanitizeTitle / sanitizeIcon', () => {
    assert.equal(Core.sanitizeTitle('  Bảng\n\tlương  '), 'Bảng lương');
    assert.equal(Core.sanitizeTitle(''), 'Trang mới');
    assert.equal(Core.sanitizeTitle(null), 'Trang mới');
    assert.equal(Core.sanitizeTitle('x'.repeat(100)).length, 60);
    assert.equal(Core.sanitizeTitle('<img src=x onerror=alert(1)>'), '<img src=x onerror=alert(1)>', 'giữ nguyên chuỗi — hiển thị bằng textContent');
    assert.equal(Core.sanitizeIcon('bi-cash-coin'), 'bi-cash-coin');
    assert.equal(Core.sanitizeIcon('bi x" onload="1'), 'bi-file-earmark');
    assert.equal(Core.sanitizeIcon(undefined), 'bi-file-earmark');
});

test('openTab: không nhân đôi tab cùng URL, chỉ focus', () => {
    let s = Core.emptyState();
    let r = open(s, '/payroll');
    s = r.state;
    r = open(s, '/assets');
    s = r.state;
    assert.equal(s.tabs.length, 2);
    const payrollId = s.tabs[0].id;
    r = open(s, '/payroll');
    assert.equal(r.existed, true);
    assert.equal(r.id, payrollId);
    assert.equal(r.state.tabs.length, 2);
    assert.equal(r.state.activeId, payrollId);
});

test('openTab nền (Ctrl+Click) không đổi tab đang chọn; tab đầu tiên luôn được chọn', () => {
    let s = open(Core.emptyState(), '/a', {}, { activate: false }).state;
    assert.equal(s.activeId, s.tabs[0].id, 'tab đầu tiên luôn active dù activate=false');
    const first = s.activeId;
    s = open(s, '/b', {}, { activate: false }).state;
    assert.equal(s.activeId, first);
    assert.equal(s.tabs.length, 2);
});

test('tối đa 12 tab: đóng tab cũ nhất, không đóng tab đang chọn hay tab vừa mở', () => {
    let s = Core.emptyState();
    for (let i = 1; i <= 12; i++) s = open(s, '/p' + i).state;
    assert.equal(s.tabs.length, 12);
    s = Core.setActive(s, s.tabs[0].id);
    const r = open(s, '/p13', {}, { activate: false });
    assert.equal(r.state.tabs.length, 12);
    assert.equal(r.evicted.length, 1);
    assert.equal(r.evicted[0].url, '/p2', 'tab cũ nhất kế tiếp bị đóng vì /p1 đang chọn');
    assert.ok(Core.findByUrl(r.state, '/p1'));
    assert.ok(Core.findByUrl(r.state, '/p13'));
});

test('closeTab chọn tab bên phải, hết thì bên trái, hết nữa thì null', () => {
    let s = Core.emptyState();
    for (const u of ['/a', '/b', '/c']) s = open(s, u).state;
    const [a, b, c] = s.tabs.map(t => t.id);
    s = Core.setActive(s, b);
    let r = Core.closeTab(s, b);
    assert.equal(r.activeId, c);
    r = Core.closeTab(r.state, c);
    assert.equal(r.activeId, a);
    r = Core.closeTab(r.state, a);
    assert.equal(r.activeId, null);
    assert.equal(r.state.tabs.length, 0);
    const s2 = Core.setActive(open(open(Core.emptyState(), '/x').state, '/y').state, 't1');
    assert.equal(Core.closeTab(s2, 't2').activeId, 't1', 'đóng tab không phải tab đang chọn thì giữ nguyên tab đang chọn');
});

test('closeOthers / closeAll', () => {
    let s = Core.emptyState();
    for (const u of ['/a', '/b', '/c']) s = open(s, u).state;
    const b = s.tabs[1].id;
    let r = Core.closeOthers(s, b);
    assert.deepEqual(r.state.tabs.map(t => t.url), ['/b']);
    assert.equal(r.state.activeId, b);
    assert.equal(r.closed.length, 2);
    r = Core.closeAll(s);
    assert.equal(r.state.tabs.length, 0);
    assert.equal(r.state.activeId, null);
    assert.equal(r.closed.length, 3);
});

test('moveTabNear đổi thứ tự (kéo thả)', () => {
    let s = Core.emptyState();
    for (const u of ['/a', '/b', '/c', '/d']) s = open(s, u).state;
    const [a, b, c, d] = s.tabs.map(t => t.id);
    assert.deepEqual(Core.moveTabNear(s, a, c, true).tabs.map(t => t.url), ['/b', '/c', '/a', '/d']);
    assert.deepEqual(Core.moveTabNear(s, d, b, false).tabs.map(t => t.url), ['/a', '/d', '/b', '/c']);
    assert.deepEqual(Core.moveTabNear(s, a, a, true).tabs.map(t => t.url), ['/a', '/b', '/c', '/d']);
    assert.equal(Core.moveTabNear(s, a, 'nope', true), s);
});

test('updateTab cập nhật tiêu đề/URL và làm sạch tiêu đề', () => {
    let s = open(Core.emptyState(), '/a').state;
    s = Core.updateTab(s, s.tabs[0].id, { url: '/a?x=1', title: '  Danh sách \n nhân sự ' });
    assert.equal(s.tabs[0].url, '/a?x=1');
    assert.equal(s.tabs[0].title, 'Danh sách nhân sự');
});

test('serialize/restore: khứ hồi giữ thứ tự + tab đang chọn; dữ liệu hỏng/độc bị loại', () => {
    let s = Core.emptyState();
    for (const u of ['/a', '/b', '/c']) s = open(s, u, { title: 'T' + u, icon: 'bi-gear' }).state;
    s = Core.setActive(s, s.tabs[1].id);
    const restored = Core.restore(Core.serialize(s), { origin: ORIGIN });
    assert.deepEqual(restored.tabs.map(t => t.url), ['/a', '/b', '/c']);
    assert.equal(restored.activeId, s.tabs[1].id);
    assert.equal(restored.tabs[0].icon, 'bi-gear');

    assert.equal(Core.restore('không phải json', { origin: ORIGIN }).tabs.length, 0);
    assert.equal(Core.restore(null, { origin: ORIGIN }).tabs.length, 0);
    assert.equal(Core.restore(JSON.stringify({ v: 2, tabs: [] }), { origin: ORIGIN }).tabs.length, 0);

    const evil = JSON.stringify({
        v: 1, active: 'zzz', seq: 3,
        tabs: [
            { id: 't1', url: 'javascript:alert(1)', title: 'x' },
            { id: 't2', url: 'https://evil.com/', title: 'x' },
            { id: 't3', url: '/ok', title: '<b>ok</b>', icon: 'bi x" onload="' },
            { id: 't3', url: '/ok2', title: 'dup id' },
            { id: 't9', url: '/ok', title: 'dup url' },
            null, 'x', 5,
        ],
    });
    const r = Core.restore(evil, { origin: ORIGIN });
    assert.deepEqual(r.tabs.map(t => t.url), ['/ok', '/ok2']);
    assert.equal(r.tabs[0].icon, 'bi-file-earmark');
    assert.notEqual(r.tabs[0].id, r.tabs[1].id);
    assert.equal(r.activeId, r.tabs[0].id, 'active không hợp lệ => tab đầu tiên');
    const next = open(r, '/new').state;
    assert.equal(new Set(next.tabs.map(t => t.id)).size, next.tabs.length, 'id sinh mới không đè id sẵn có');
});

test('restore giới hạn số tab', () => {
    let s = Core.emptyState();
    for (let i = 0; i < 12; i++) s = open(s, '/p' + i).state;
    assert.equal(Core.restore(Core.serialize(s), { origin: ORIGIN, max: 5 }).tabs.length, 5);
});

test('storageKey theo user id, id lạ => null', () => {
    assert.equal(Core.storageKey(7), 'pcrm.tabs.v1.u7');
    assert.equal(Core.storageKey('42', 'tabs.enabled'), 'pcrm.tabs.enabled.v1.u42');
    for (const bad of [null, undefined, '', 'abc', '7;drop', '-1', '1.5']) assert.equal(Core.storageKey(bad), null);
});

test('classifyClick: click thường mở/chuyển tab; Ctrl/Cmd/chuột giữa mở nền; target=_blank/download/Shift để trình duyệt xử lý', () => {
    const base = { button: 0, href: ORIGIN + '/assets', target: '', download: false };
    assert.equal(Core.classifyClick(base, ORIGIN), 'open');
    assert.equal(Core.classifyClick({ ...base, ctrlKey: true }, ORIGIN), 'background');
    assert.equal(Core.classifyClick({ ...base, metaKey: true }, ORIGIN), 'background');
    assert.equal(Core.classifyClick({ ...base, button: 1 }, ORIGIN), 'background');
    assert.equal(Core.classifyClick({ ...base, target: '_blank' }, ORIGIN), 'none');
    assert.equal(Core.classifyClick({ ...base, download: true }, ORIGIN), 'none');
    assert.equal(Core.classifyClick({ ...base, noTab: true }, ORIGIN), 'none');
    assert.equal(Core.classifyClick({ ...base, shiftKey: true }, ORIGIN), 'none');
    assert.equal(Core.classifyClick({ ...base, altKey: true }, ORIGIN), 'none');
    assert.equal(Core.classifyClick({ ...base, button: 2 }, ORIGIN), 'none');
    assert.equal(Core.classifyClick({ ...base, defaultPrevented: true }, ORIGIN), 'none');
    assert.equal(Core.classifyClick({ ...base, href: 'https://evil.com/x' }, ORIGIN), 'none');
    assert.equal(Core.classifyClick({ ...base, href: ORIGIN + '/logout' }, ORIGIN), 'none');
    assert.equal(Core.classifyClick({ ...base, href: 'javascript:void(0)' }, ORIGIN), 'none');
});

test('trạng thái bất biến: hàm biến đổi không sửa state cũ', () => {
    const s = open(Core.emptyState(), '/a').state;
    const snapshot = JSON.stringify(s);
    open(s, '/b');
    Core.closeTab(s, s.tabs[0].id);
    Core.updateTab(s, s.tabs[0].id, { title: 'x' });
    assert.equal(JSON.stringify(s), snapshot);
});
