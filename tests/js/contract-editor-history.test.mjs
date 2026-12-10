import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// File UMD trong public/js: nạp mã nguồn và chạy với `module` giả (giống tests/js/page-tabs-core.test.mjs).
const load = (name) => {
    const sandbox = { exports: {} };
    new Function('module', 'self', readFileSync(new URL('../../public/js/' + name, import.meta.url), 'utf8'))(sandbox, undefined);
    return sandbox.exports;
};const H = load('contract-editor-history.js');

test('mặc định 100 bước hoàn tác (101 ảnh chụp)', () => {
    assert.equal(H.STEPS, 100);
    let s = H.create();
    for (let i = 0; i <= 150; i++) s = H.push(s, 'v' + i);
    assert.equal(s.stack.length, 101);
    assert.equal(H.current(s), 'v150');
    let undos = 0;
    while (H.canUndo(s)) { s = H.undo(s); undos++; }
    assert.equal(undos, 100);
    assert.equal(H.current(s), 'v50');
});

test('push bỏ qua ảnh trùng và giá trị không phải chuỗi; không sửa trạng thái cũ', () => {
    const a = H.push(H.create(3), 'x');
    assert.equal(H.push(a, 'x'), a);
    assert.equal(H.push(a, null), a);
    const b = H.push(a, 'y');
    assert.deepEqual(a.stack, ['x']);
    assert.deepEqual(b.stack, ['x', 'y']);
});

test('undo/redo và nhánh mới xóa phần redo', () => {
    let s = H.create(5);
    ['a', 'b', 'c'].forEach((v) => { s = H.push(s, v); });
    s = H.undo(H.undo(s));
    assert.equal(H.current(s), 'a');
    assert.equal(H.canUndo(s), false);
    assert.equal(H.undo(s), s);
    s = H.redo(s);
    assert.equal(H.current(s), 'b');
    s = H.push(s, 'z');
    assert.equal(H.canRedo(s), false);
    assert.deepEqual(s.stack, ['a', 'b', 'z']);
});

test('reset giữ giới hạn và chỉ còn một ảnh', () => {
    let s = H.create(2);
    ['a', 'b', 'c'].forEach((v) => { s = H.push(s, v); });
    s = H.reset(s, 'n');
    assert.deepEqual(s.stack, ['n']);
    assert.equal(s.limit, 3);
    assert.equal(H.canUndo(s), false);
    assert.equal(H.current(H.create()), null);
});
